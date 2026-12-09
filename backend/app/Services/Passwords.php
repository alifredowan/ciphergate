<?php

namespace App\Services;

use App\Crypto\Rsa;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Decrypts RSA-encrypted form fields and enforces the password policy. */
class Passwords
{
    public function __construct(private ServerKeys $keys, private XRay $xray) {}

    public function reveal(string $cipher, string $field = 'password'): string
    {
        try {
            $plain = Rsa::decrypt((string) base64_decode($cipher, true), $this->keys->get('transport'));
        } catch (RuntimeException) {
            throw ValidationException::withMessages([$field => 'Could not decrypt the field. Reload the page.']);
        }
        $this->xray->add("Server decrypted '{$field}' with RSA-OAEP", 'Received ciphertext: '.XRay::short($cipher));

        return $plain;
    }

    public function enforcePolicy(string $password, string $username): void
    {
        $rules = [
            'At least 10 characters' => mb_strlen($password) >= 10,
            'At most 72 characters' => strlen($password) <= 72,
            'An uppercase letter' => preg_match('/[A-Z]/', $password) === 1,
            'A lowercase letter' => preg_match('/[a-z]/', $password) === 1,
            'A number' => preg_match('/\d/', $password) === 1,
            'A symbol' => preg_match('/[^A-Za-z0-9]/', $password) === 1,
            'Must not contain your username' => ! str_contains(strtolower($password), strtolower($username)),
        ];
        $failed = array_keys(array_filter($rules, fn ($ok) => ! $ok));
        if ($failed) {
            throw ValidationException::withMessages(['password' => 'Password needs: '.implode(', ', $failed)]);
        }
    }
}
