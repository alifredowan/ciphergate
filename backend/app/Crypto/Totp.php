<?php

namespace App\Crypto;

/** Time-based one-time passwords (RFC 6238), compatible with Google Authenticator. */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function secret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    public static function base32Encode(string $data): string
    {
        $bits = '';
        foreach (str_split($data) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(
            fn ($chunk) => self::ALPHABET[bindec(str_pad($chunk, 5, '0'))],
            str_split($bits, 5),
        ));
    }

    private static function base32Decode(string $text): string
    {
        $bits = '';
        foreach (str_split($text) as $char) {
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(
            fn ($byte) => chr(bindec($byte)),
            array_filter(str_split($bits, 8), fn ($b) => strlen($b) === 8),
        ));
    }

    public static function code(string $secret, int $counter): string
    {
        $hmac = hash_hmac('sha1', pack('J', $counter), self::base32Decode($secret), true);
        $offset = ord($hmac[19]) & 0x0F; // dynamic truncation
        $number = unpack('N', substr($hmac, $offset, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($number % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Accepts the previous, current and next 30 s window. Returns the matched
     * counter (so a code cannot be replayed) or null.
     */
    public static function verify(string $secret, string $code, int $lastCounter = 0, ?int $time = null): ?int
    {
        $now = intdiv($time ?? time(), 30);
        foreach ([$now - 1, $now, $now + 1] as $counter) {
            if ($counter > $lastCounter && hash_equals(self::code($secret, $counter), $code)) {
                return $counter;
            }
        }

        return null;
    }
}
