<?php

namespace Tests\Feature;

use App\Crypto\Cipher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ToolsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->user = User::create([
            'name' => 'T', 'username' => 'tester', 'email' => 't@example.test', 'password' => 'Str0ng-Passw0rd!',
            'totp_secret' => 'JBSWY3DPEHPK3PXP', 'totp_enabled' => true, 'public_key' => ['n' => '1', 'e' => '1'],
            'private_key' => 'x', 'private_key_recovery' => 'x',
        ]);
        $this->actingAs($this->user)->withHeader('Referer', 'http://localhost:8765');
    }

    public function test_text_round_trip(): void
    {
        $plain = "  hello\nworld\t ";
        $out = $this->postJson('/api/tools/encrypt', ['key' => 'my-secret-key', 'text' => $plain])->assertOk()->json('output');
        $this->assertStringStartsWith('CG1.', $out);
        $this->assertStringNotContainsString('hello', $out);

        $this->postJson('/api/tools/decrypt', ['key' => 'my-secret-key', 'text' => $out])->assertOk()->assertJsonPath('output', $plain);
    }

    public function test_multibyte_text_at_the_limit_can_be_decrypted(): void
    {
        $plain = str_repeat("\u{1F512}", 100000);
        $out = $this->postJson('/api/tools/encrypt', ['key' => 'my-secret-key', 'text' => $plain])->assertOk()->json('output');

        $this->postJson('/api/tools/decrypt', ['key' => 'my-secret-key', 'text' => $out])
            ->assertOk()->assertJsonPath('output', $plain);
    }

    public function test_file_round_trip_keeps_name_and_bytes(): void
    {
        $bytes = random_bytes(5000);
        $file = UploadedFile::fake()->createWithContent('photo.png', $bytes);
        $encrypted = $this->post('/api/tools/encrypt', ['key' => 'my-secret-key', 'file' => $file], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('filename', 'photo.png.cgv')->json('content');

        $upload = UploadedFile::fake()->createWithContent('photo.png.cgv', base64_decode($encrypted));
        $result = $this->post('/api/tools/decrypt', ['key' => 'my-secret-key', 'file' => $upload], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('filename', 'photo.png');
        $this->assertSame($bytes, base64_decode($result->json('content')));
    }

    public function test_wrong_key_fails_and_locks_after_three_tries(): void
    {
        $out = $this->postJson('/api/tools/encrypt', ['key' => 'my-secret-key', 'text' => 'secret'])->json('output');
        $try = fn () => $this->postJson('/api/tools/decrypt', ['key' => 'wrong-key-123', 'text' => $out]);

        $try()->assertStatus(422)->assertJsonPath('attempts_left', 2);
        $try()->assertStatus(422);
        $try()->assertStatus(429);
        $this->postJson('/api/tools/decrypt', ['key' => 'my-secret-key', 'text' => $out])->assertStatus(429);
    }

    public function test_changed_ciphertext_is_detected(): void
    {
        $blob = Cipher::encrypt('data', 'my-secret-key', ['kind' => 'text']);
        $blob[60] = $blob[60] ^ "\x01";

        $this->expectExceptionMessage('Wrong key, or the data was changed.');
        Cipher::decrypt($blob, 'my-secret-key');
    }

    public function test_output_depends_on_application_secret(): void
    {
        $blob = Cipher::encrypt('data', 'my-secret-key', ['kind' => 'text']);
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]); // a different installation

        $this->expectExceptionMessage('Wrong key, or the data was changed.');
        Cipher::decrypt($blob, 'my-secret-key'); // right key k, other application
    }

    public function test_hash_tool_known_values_and_verify(): void
    {
        $r = $this->postJson('/api/tools/hash', ['text' => 'abc', 'expected' => 'BA7816BF8F01CFEA414140DE5DAE2223B00361A396177A9CB410FF61F20015AD'])->assertOk();
        $this->assertSame('sha256', $r->json('match'));
        $this->assertSame('a9993e364706816aba3e25717850c26c9cd0d89d', hash('sha1', 'abc'));

        $this->postJson('/api/tools/hash', ['text' => 'abc', 'expected' => 'deadbeef'])->assertJsonPath('match', false);
        $this->postJson('/api/tools/hash', ['text' => " \n\t"])
            ->assertOk()->assertJsonPath('hashes.0.hash', hash('sha256', " \n\t"));

        $file = UploadedFile::fake()->createWithContent('a.txt', 'abc');
        $this->post('/api/tools/hash', ['file' => $file], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('hashes.0.hash', hash('sha256', 'abc'));
    }
}
