<?php

namespace App\Crypto;

use RuntimeException;

/** AES-256-GCM encryption and password-based key wrapping. */
class Envelope
{
    private const ITERATIONS = 210000;

    /** Returns base64(iv || tag || ciphertext). GCM detects any modification. */
    public static function seal(string $plain, string $key): string
    {
        $iv = random_bytes(12);
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);

        return base64_encode($iv.$tag.$cipher);
    }

    public static function open(string $sealed, string $key): string
    {
        $raw = base64_decode($sealed, true);
        if ($raw === false || strlen($raw) < 28) {
            throw new RuntimeException('Corrupted ciphertext.');
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        if ($plain === false) {
            throw new RuntimeException('Wrong key or tampered data.');
        }

        return $plain;
    }

    /** Protect a private key with a secret only the user knows (PBKDF2 -> AES). */
    public static function wrapWithSecret(array $privateKey, string $secret): string
    {
        $salt = random_bytes(16);
        $key = hash_pbkdf2('sha256', $secret, $salt, self::ITERATIONS, 32, true);

        return base64_encode($salt).':'.self::seal(json_encode($privateKey), $key);
    }

    public static function unwrapWithSecret(string $wrapped, string $secret): array
    {
        [$salt, $sealed] = explode(':', $wrapped, 2);
        $key = hash_pbkdf2('sha256', $secret, base64_decode($salt), self::ITERATIONS, 32, true);

        return json_decode(self::open($sealed, $key), true);
    }
}
