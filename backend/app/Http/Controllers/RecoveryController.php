<?php

namespace App\Http\Controllers;

use App\Crypto\Envelope;
use App\Crypto\Totp;
use App\Models\User;
use App\Services\Audit;
use App\Services\Lockout;
use App\Services\Notifier;
use App\Services\Passwords;
use App\Services\XRay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Password reset needs BOTH the emailed code and the user's recovery key. */
class RecoveryController extends Controller
{
    public function request(Request $request, Notifier $notifier, XRay $xray)
    {
        $email = strtolower($request->validate(['email' => 'required|email|max:200'])['email']);

        if (User::where('email', $email)->exists()) {
            $code = (string) random_int(100000, 999999);
            DB::table('reset_codes')->upsert([[
                'email' => $email,
                'code_hash' => hash_hmac('sha256', $code, config('app.key')),
                'expires_at' => now()->addMinutes(10),
            ]], ['email'], ['code_hash', 'expires_at']);
            $notifier->send($email, 'Your CipherGate reset code', "Your password reset code is {$code}. It expires in 10 minutes.");
        }
        $xray->add('No account enumeration', 'Same reply whether or not the email exists');

        return ['message' => 'If that email is registered, a code has been sent.'];
    }

    public function reset(Request $request, Passwords $passwords, Lockout $lockout, Audit $audit, Notifier $notifier, XRay $xray)
    {
        $data = $request->validate([
            'email' => 'required|email|max:200',
            'code' => 'required|digits:6',
            'recovery_cipher' => 'required|string|max:600',
            'password_cipher' => 'required|string|max:600',
        ]);
        $email = strtolower($data['email']);
        $key = "reset:{$email}";
        $lockout->ensureNotLocked($key);

        $user = User::where('email', $email)->first();
        $row = DB::table('reset_codes')->where('email', $email)->first();
        $codeOk = $user && $row && now()->lt($row->expires_at)
            && hash_equals($row->code_hash, hash_hmac('sha256', $data['code'], config('app.key')));
        if (! $codeOk) {
            $lockout->fail($key, 'Invalid code or recovery key.');
        }

        $recovery = strtoupper(trim($passwords->reveal($data['recovery_cipher'], 'recovery key')));
        try {
            $privateKey = Envelope::unwrapWithSecret($user->private_key_recovery, $recovery);
        } catch (RuntimeException) {
            $lockout->fail($key, 'Invalid code or recovery key.');
        }

        $password = $passwords->reveal($data['password_cipher']);
        $passwords->enforcePolicy($password, $user->username);
        $newRecovery = implode('-', str_split(Totp::base32Encode(random_bytes(15)), 6));

        $changes = [
            'password' => $password,
            'private_key' => Envelope::wrapWithSecret($privateKey, $password),
            'private_key_recovery' => Envelope::wrapWithSecret($privateKey, $newRecovery),
            'password_changed_at' => now(),
        ];

        $updated = DB::transaction(function () use ($email, $row, $user, $changes) {
            $consumed = DB::table('reset_codes')->where('email', $email)
                ->where('code_hash', $row->code_hash)->where('expires_at', '>', now())->delete();
            if (! $consumed) {
                return false;
            }

            $user->update($changes);
            DB::table('sessions')->where('user_id', $user->id)->delete();

            return true;
        });
        if (! $updated) {
            $lockout->fail($key, 'Invalid code or recovery key.');
        }
        if ($request->user('web')?->is($user)) {
            auth('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
        $lockout->clear($key);
        $lockout->clear("login:{$user->username}");
        $audit->record('password_reset', $user->id);
        $notifier->send($email, 'Your CipherGate password was changed', 'Your password was reset. Contact an administrator if this was not you.');
        $xray->add('Private key re-wrapped', 'Vault files stay readable; the old recovery key is now useless');

        return ['recovery_key' => $newRecovery];
    }
}
