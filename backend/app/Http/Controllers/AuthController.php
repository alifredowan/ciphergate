<?php

namespace App\Http\Controllers;

use App\Crypto\Envelope;
use App\Crypto\Rsa;
use App\Crypto\Totp;
use App\Models\User;
use App\Services\Audit;
use App\Services\Lockout;
use App\Services\Notifier;
use App\Services\Passwords;
use App\Services\ServerKeys;
use App\Services\XRay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function __construct(
        private Passwords $passwords,
        private Lockout $lockout,
        private Audit $audit,
        private Notifier $notifier,
        private XRay $xray,
    ) {}

    public function publicKey(ServerKeys $keys)
    {
        return ['jwk' => Rsa::toJwk($keys->get('transport')), 'demo' => (bool) config('ciphergate.demo')];
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'username' => ['required', 'string', 'regex:/^[a-zA-Z0-9_]{3,20}$/'],
            'email' => 'required|email|max:200',
            'password_cipher' => 'required|string|max:600',
        ]);
        $data['username'] = strtolower($data['username']);
        $data['email'] = strtolower($data['email']);
        validator($data, ['username' => 'unique:users', 'email' => 'unique:users'])->validate();

        $password = $this->passwords->reveal($data['password_cipher']);
        $this->passwords->enforcePolicy($password, $data['username']);

        $started = microtime(true);
        $keys = Rsa::generate(2048);
        $this->xray->add('RSA-2048 key pair generated', sprintf('%.2f s | n = %s', microtime(true) - $started, XRay::short($keys['n'])));

        $recovery = implode('-', str_split(Totp::base32Encode(random_bytes(15)), 6));

        $user = User::create([
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => $data['email'],
            'password' => $password, // hashed by the model cast (Argon2id)
            'totp_secret' => Totp::secret(),
            'public_key' => Rsa::publicPart($keys),
            'private_key' => Envelope::wrapWithSecret($keys, $password),
            'private_key_recovery' => Envelope::wrapWithSecret($keys, $recovery),
            'password_changed_at' => now(),
        ]);

        $this->xray->add('Password hashed with Argon2id', 'The password hash is stored on the server');
        $this->xray->add('Private key wrapped', 'PBKDF2-SHA256 (210,000 rounds) then AES-256-GCM');
        $this->audit->record('register', $user->id, $user->username);

        $this->startChallenge($request, $user);

        return response()->json($this->setupPayload($user) + ['recovery_key' => $recovery], 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'username' => 'required|string|max:20',
            'password_cipher' => 'required|string|max:600',
        ]);
        $username = strtolower($data['username']);
        $key = "login:{$username}";

        $this->lockout->ensureNotLocked($key);
        $password = $this->passwords->reveal($data['password_cipher']);
        $user = User::where('username', $username)->first(); // parameterised query

        // Always run one hash check, so unknown usernames take the same time.
        $hash = $user?->password ?? cache()->rememberForever('dummy-hash', fn () => Hash::make(Str::random(32)));
        if (! Hash::check($password, $hash) || ! $user) {
            if ($user) {
                $this->logEvent($request, $user, 'wrong password');
            }
            $this->audit->record('login_failed', $user?->id, $username);
            $this->lockout->fail($key, 'Incorrect username or password.');
        }

        $this->lockout->clear($key);
        $this->xray->add('Argon2id hash verified', 'The submitted password matched the stored hash');

        $this->startChallenge($request, $user);

        return $user->totp_enabled ? ['step' => 'otp'] : $this->setupPayload($user);
    }

    public function verifyOtp(Request $request)
    {
        $data = $request->validate(['code' => 'required|digits:6']);
        $user = User::find($request->session()->get('pending_user'));
        abort_unless($user && hash_equals(
            hash('sha256', $user->password),
            (string) $request->session()->get('pending_password'),
        ), 401, 'Please sign in again.');

        $key = "otp:{$user->id}";
        $this->lockout->ensureNotLocked($key);

        $counter = Totp::verify($user->totp_secret, $data['code'], (int) $user->totp_counter);
        if ($counter === null || ! User::whereKey($user->id)
            ->where('totp_counter', '<', $counter)
            ->where('password', $user->password)
            ->update(['totp_counter' => $counter, 'totp_enabled' => true])) {
            $this->logEvent($request, $user, 'wrong 2FA code');
            $this->audit->record('otp_failed', $user->id);
            $this->lockout->fail($key, 'Incorrect or already used code.');
        }
        $this->lockout->clear($key);
        $this->xray->add('TOTP code verified', "HMAC-SHA1 over time step {$counter}");

        $request->session()->forget(['pending_user', 'pending_password']);
        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        $this->checkDevice($request, $user);
        $this->logEvent($request, $user, 'success');
        $this->audit->record('login', $user->id);

        return ['user' => $this->present($user)];
    }

    public function me(Request $request)
    {
        $user = $request->user('web');

        return ['user' => $user ? $this->present($user) : null];
    }

    public function logout(Request $request)
    {
        $this->audit->record('logout', $request->user()->id);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return ['ok' => true];
    }

    private function present(User $user): array
    {
        return $user->only('id', 'name', 'username', 'email', 'role');
    }

    private function startChallenge(Request $request, User $user): void
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->put([
            'pending_user' => $user->id,
            'pending_password' => hash('sha256', $user->password),
        ]);
    }

    private function setupPayload(User $user): array
    {
        $label = rawurlencode("CipherGate:{$user->username}");

        return [
            'step' => 'setup',
            'secret' => $user->totp_secret,
            'otpauth' => "otpauth://totp/{$label}?secret={$user->totp_secret}&issuer=CipherGate",
        ];
    }

    private function deviceName(Request $request): string
    {
        $agent = (string) $request->userAgent();
        $find = function (array $options) use ($agent) {
            foreach ($options as $needle => $name) {
                if (str_contains($agent, $needle)) {
                    return $name;
                }
            }

            return 'Unknown';
        };

        return $find(['Edg/' => 'Edge', 'OPR/' => 'Opera', 'Firefox/' => 'Firefox', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari'])
            .' on '.$find(['Windows' => 'Windows', 'Android' => 'Android', 'iPhone' => 'iPhone', 'Mac OS' => 'macOS', 'Linux' => 'Linux']);
    }

    private function logEvent(Request $request, User $user, string $result): void
    {
        $user->loginEvents()->create(['result' => $result, 'device' => $this->deviceName($request), 'ip' => $request->ip()]);
    }

    /** A random HttpOnly cookie identifies the browser; only its hash is stored. */
    private function checkDevice(Request $request, User $user): void
    {
        $token = $request->cookie('cg_device') ?: Str::random(40);
        $device = $user->devices()->firstOrNew(['token_hash' => hash('sha256', $token)]);
        $isNew = ! $device->exists;
        $device->fill(['label' => $this->deviceName($request), 'ip' => $request->ip(), 'last_seen_at' => now()])->save();
        Cookie::queue('cg_device', $token, 60 * 24 * 365, '/', null, $request->secure(), true, false, 'lax');

        if ($isNew) {
            $this->notifier->send($user->email, 'New device sign-in to your CipherGate account',
                "Hello {$user->name},\n\nYour account was just used on a new device.\n\nDevice: {$device->label}\nIP: {$device->ip}\nTime: ".now()->toDayDateTimeString()."\n\nIf this was not you, reset your password now.");
            $this->xray->add('New device detected', "Alert emailed for {$device->label}");
        }
    }
}
