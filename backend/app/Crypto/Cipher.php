<?php

namespace App\Crypto;

use RuntimeException;

/**
 * The key-based "Cipher Tool": text or any file <-> encrypted text or .cgv file.
 *
 * The user's key k is stretched with PBKDF2, then mixed with a secret that
 * lives only in this application's APP_KEY (HKDF). So the right key k alone
 * is not enough: no other program can decrypt the output.
 *
 * File layout:  "CGV1" | salt (16) | iv (12) | GCM tag (16) | ciphertext
 * Ciphertext holds: 2-byte header length | JSON header | data
 */
class Cipher
{
    private const MAGIC = 'CGV1';
    private const ITERATIONS = 210000;
    private const TEXT_PREFIX = 'CG1.';

    public static function encrypt(string $data, string $key, array $meta): string
    {
        $salt = random_bytes(16);
        $iv = random_bytes(12);
        $header = json_encode($meta);
        $plain = pack('n', strlen($header)).$header.$data;

        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::deriveKey($key, $salt), OPENSSL_RAW_DATA, $iv, $tag, self::MAGIC);

        return self::MAGIC.$salt.$iv.$tag.$cipher;
    }

    /** @return array{meta: array, data: string} */
    public static function decrypt(string $blob, string $key): array
    {
        if (strlen($blob) < 48 || ! str_starts_with($blob, self::MAGIC)) {
            throw new RuntimeException('This is not CipherGate encrypted data.');
        }
        $salt = substr($blob, 4, 16);
        $iv = substr($blob, 20, 12);
        $tag = substr($blob, 32, 16);

        $plain = openssl_decrypt(substr($blob, 48), 'aes-256-gcm', self::deriveKey($key, $salt), OPENSSL_RAW_DATA, $iv, $tag, self::MAGIC);
        if ($plain === false) {
            throw new RuntimeException('Wrong key, or the data was changed.');
        }

        $length = unpack('n', $plain)[1];

        return ['meta' => json_decode(substr($plain, 2, $length), true) ?: [], 'data' => substr($plain, 2 + $length)];
    }

    /** Encrypted text is the same bytes in base64, with a recognisable prefix. */
    public static function toText(string $blob): string
    {
        return self::TEXT_PREFIX.chunk_split(base64_encode($blob), 76, "\n");
    }

    public static function fromText(string $text): string
    {
        $text = trim($text);
        if (! str_starts_with($text, self::TEXT_PREFIX)) {
            throw new RuntimeException('This is not CipherGate encrypted text.');
        }
        $blob = base64_decode(preg_replace('/\s+/', '', substr($text, strlen(self::TEXT_PREFIX))), true);
        if ($blob === false) {
            throw new RuntimeException('The encrypted text is damaged.');
        }

        return $blob;
    }

    private static function deriveKey(string $key, string $salt): string
    {
        $stretched = hash_pbkdf2('sha256', $key, $salt, self::ITERATIONS, 32, true);
        $pepper = hash_hmac('sha256', 'ciphergate-cipher-tool-v1', (string) config('app.key'), true);

        return hash_hkdf('sha256', $stretched, 32, 'ciphergate-aes-key', $pepper);
    }
}
