<?php

namespace Tests\Feature;

use App\Crypto\Rsa;
use App\Crypto\Totp;
use App\Models\DemoMail;
use App\Models\User;
use App\Services\Audit;
use App\Services\ServerKeys;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityFlowTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Str0ng-Passw0rd!';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->withHeader('Referer', 'http://localhost:8765');
    }

    /** Encrypt a field the way the browser does. */
    private function enc(string $value): string
    {
        return base64_encode(Rsa::encrypt($value, app(ServerKeys::class)->get('transport')));
    }

    private function register(string $name = 'alice'): User
    {
        $response = $this->postJson('/api/register', [
            'name' => ucfirst($name), 'username' => $name, 'email' => "$name@example.test",
            'password_cipher' => $this->enc(self::PASSWORD),
        ])->assertCreated();
        $this->assertNotEmpty($response->json('recovery_key'));
        $this->recovery = $response->json('recovery_key');

        return User::where('username', $name)->firstOrFail();
    }

    private string $recovery = '';

    private function otp(User $user, int $offset = 0): string
    {
        return Totp::code($user->totp_secret, intdiv(time(), 30) + $offset);
    }

    public function test_register_confirm_2fa_and_alert_new_device(): void
    {
        $user = $this->register();
        $this->assertStringStartsWith('$argon2id$', $user->password);
        $this->getJson('/api/dashboard')->assertUnauthorized(); // password alone is not enough
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/admin')->assertRedirect('/login');
        $this->getJson('/api/lab/mailbox')->assertUnauthorized();

        $firstCode = $this->otp($user);
        $this->postJson('/api/otp', ['code' => $firstCode])->assertOk();
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('stats.devices', 1);
        $this->getJson('/api/lab/mailbox')->assertForbidden();
        $this->assertSame(1, DemoMail::where('subject', 'like', 'New device%')->count());

        $this->postJson('/api/logout')->assertOk();
        $this->postJson('/api/login', ['username' => $user->username, 'password_cipher' => $this->enc(self::PASSWORD)])
            ->assertOk()->assertJsonPath('step', 'otp');
        $this->getJson('/api/dashboard')->assertUnauthorized();
        $this->postJson('/api/otp', ['code' => $firstCode])->assertUnprocessable();
        $this->postJson('/api/otp', ['code' => $this->otp($user, 1)])->assertOk();
    }

    public function test_weak_password_is_refused(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Bob', 'username' => 'bob', 'email' => 'bob@example.test', 'password_cipher' => $this->enc('abc123'),
        ])->assertStatus(422)->assertJsonValidationErrors('password');
    }

    public function test_dashboard_search_treats_wildcards_as_literal_text(): void
    {
        $user = $this->register();
        foreach (['100% ready', '1000 ready'] as $label) {
            $user->devices()->create([
                'label' => $label, 'token_hash' => hash('sha256', $label),
                'ip' => '127.0.0.1', 'last_seen_at' => now(),
            ]);
        }

        $this->actingAs($user)->getJson('/api/dashboard?q=100%25%20READY')
            ->assertOk()->assertJsonCount(1, 'devices')->assertJsonPath('devices.0.label', '100% ready');
    }

    public function test_account_locks_after_three_failures(): void
    {
        $this->register();
        $attempt = fn (string $password) => $this->postJson('/api/login', ['username' => 'alice', 'password_cipher' => $this->enc($password)]);

        $attempt('nope')->assertStatus(422)->assertJsonPath('attempts_left', 2);
        $attempt('nope')->assertStatus(422);
        $attempt('nope')->assertStatus(429)->assertJsonPath('locked_seconds', 60);
        $attempt(self::PASSWORD)->assertStatus(429); // even the right one

        $this->travel(61)->seconds();
        $attempt(self::PASSWORD)->assertOk();
    }

    public function test_vault_encrypts_and_only_owner_can_open(): void
    {
        $user = $this->register();
        $this->postJson('/api/otp', ['code' => $this->otp($user)])->assertOk();

        $id = $this->postJson('/api/vault', ['title' => 'Diary', 'text' => 'top secret text'])->assertCreated()->json('item.id');
        $this->assertStringNotContainsString('top secret', base64_decode(DB::table('vault_items')->value('ciphertext')));

        $content = $this->postJson("/api/vault/$id/decrypt", ['password_cipher' => $this->enc(self::PASSWORD)])->assertOk()->json('content');
        $this->assertSame('top secret text', base64_decode($content));

        $mallory = $this->register('mallory');
        $this->actingAs($mallory)->getJson("/api/vault/$id")->assertNotFound();
    }

    public function test_recovery_keeps_vault_readable(): void
    {
        $user = $this->register();
        $recovery = $this->recovery;
        $this->postJson('/api/otp', ['code' => $this->otp($user)])->assertOk();
        $id = $this->postJson('/api/vault', ['title' => 'Note', 'text' => 'keep me'])->json('item.id');

        $this->postJson('/api/recovery/request', ['email' => 'alice@example.test'])->assertOk();
        preg_match('/\d{6}/', DemoMail::latest('id')->value('body'), $m);
        $this->postJson('/api/recovery/reset', [
            'email' => 'alice@example.test', 'code' => $m[0],
            'recovery_cipher' => $this->enc($recovery), 'password_cipher' => $this->enc('weak'),
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
        $new = 'An0ther-Passw0rd!';
        $this->postJson('/api/recovery/reset', [
            'email' => 'alice@example.test', 'code' => $m[0],
            'recovery_cipher' => $this->enc($recovery), 'password_cipher' => $this->enc($new),
        ])->assertOk();

        $content = $this->actingAs($user->fresh())->postJson("/api/vault/$id/decrypt", ['password_cipher' => $this->enc($new)])->assertOk()->json('content');
        $this->assertSame('keep me', base64_decode($content));
    }

    public function test_admin_area_is_protected_and_audit_detects_tampering(): void
    {
        $user = $this->register();
        $this->actingAs($user)->getJson('/api/admin/users')->assertForbidden();

        $user->forceFill(['role' => 'admin'])->save();
        $this->actingAs($user)->getJson('/api/admin/users?q=ali')->assertOk()->assertJsonCount(1, 'users');

        $audit = app(Audit::class);
        $audit->record('second', $user->id);
        $this->assertTrue($audit->verify()['intact']);

        DB::table('audit_logs')->orderBy('id')->limit(1)->update(['details' => 'forged']);
        $this->assertFalse($audit->verify()['intact']);
    }

    public function test_sql_injection_text_is_only_data(): void
    {
        $this->register();
        $this->postJson('/api/lab/sqli', ['input' => "' OR '1'='1"])->assertOk()->assertJsonPath('matches', 0);
        $this->assertSame(1, User::count());
    }

    public function test_security_headers_are_sent(): void
    {
        $this->getJson('/api/public-key')->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Content-Security-Policy');
    }
}
