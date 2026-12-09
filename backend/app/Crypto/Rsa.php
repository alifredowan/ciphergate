<?php

namespace App\Crypto;

use GMP;
use InvalidArgumentException;
use RuntimeException;

/**
 * RSA implemented from first principles (RFC 8017). GMP is used only for
 * big-integer arithmetic; the algorithm itself is written here.
 *
 *  - Key generation with Miller-Rabin primality testing
 *  - RSAES-OAEP (SHA-256, MGF1) encryption and decryption
 *  - RSASSA-PSS (SHA-256) signatures
 */
class Rsa
{
    private const E = 65537;
    private const HASH = 'sha256';
    private const HLEN = 32;

    /** Return a key pair as hex strings: n, e, d, p, q, dp, dq, qinv. */
    public static function generate(int $bits = 2048): array
    {
        $e = gmp_init(self::E);

        do {
            $p = self::randomPrime(intdiv($bits, 2));
            $q = self::randomPrime(intdiv($bits, 2));
            // Euler's totient of n = p*q
            $phi = gmp_mul(gmp_sub($p, 1), gmp_sub($q, 1));
        } while (gmp_cmp($p, $q) === 0 || gmp_cmp(gmp_gcd($e, $phi), 1) !== 0);

        $n = gmp_mul($p, $q);
        $d = self::modInverse($e, $phi);

        return array_map(fn (GMP $v) => gmp_strval($v, 16), [
            'n' => $n,
            'e' => $e,
            'd' => $d,
            'p' => $p,
            'q' => $q,
            'dp' => gmp_mod($d, gmp_sub($p, 1)),
            'dq' => gmp_mod($d, gmp_sub($q, 1)),
            'qinv' => self::modInverse($q, $p),
        ]);
    }

    public static function publicPart(array $key): array
    {
        return ['n' => $key['n'], 'e' => $key['e']];
    }

    /** Public key as a JSON Web Key, so the browser's Web Crypto can import it. */
    public static function toJwk(array $key): array
    {
        $b64 = fn (string $hex) => rtrim(strtr(base64_encode(self::i2osp(gmp_init($hex, 16))), '+/', '-_'), '=');

        return ['kty' => 'RSA', 'n' => $b64($key['n']), 'e' => $b64($key['e']), 'alg' => 'RSA-OAEP-256', 'ext' => true];
    }

    // ---------------------------------------------------------------- primes

    /** Miller-Rabin: a composite passes one round with probability <= 1/4. */
    public static function isProbablePrime(GMP $n, int $rounds = 40): bool
    {
        if (gmp_cmp($n, 2) < 0) {
            return false;
        }
        foreach ([2, 3, 5, 7, 11, 13, 17, 19, 23, 29, 31, 37, 41, 43, 47, 53, 59, 61, 67, 71, 73, 79, 83, 89, 97] as $small) {
            if (gmp_cmp($n, $small) === 0) {
                return true;
            }
            if (gmp_cmp(gmp_mod($n, $small), 0) === 0) {
                return false;
            }
        }

        // write n - 1 as 2^s * d with d odd
        $nm1 = gmp_sub($n, 1);
        $d = $nm1;
        $s = 0;
        while (gmp_cmp(gmp_mod($d, 2), 0) === 0) {
            $d = gmp_div_q($d, 2);
            $s++;
        }

        for ($i = 0; $i < $rounds; $i++) {
            $a = gmp_random_range(2, gmp_sub($n, 2));
            $x = gmp_powm($a, $d, $n);
            if (gmp_cmp($x, 1) === 0 || gmp_cmp($x, $nm1) === 0) {
                continue;
            }
            for ($r = 1; $r < $s; $r++) {
                $x = gmp_powm($x, 2, $n);
                if (gmp_cmp($x, $nm1) === 0) {
                    continue 2;
                }
            }

            return false;
        }

        return true;
    }

    private static function randomPrime(int $bits): GMP
    {
        $bytes = intdiv($bits, 8);
        do {
            $raw = random_bytes($bytes); // cryptographically secure source
            $raw[0] = chr(ord($raw[0]) | 0xC0); // top two bits: n has full length
            $raw[$bytes - 1] = chr(ord($raw[$bytes - 1]) | 0x01); // odd
            $candidate = gmp_import($raw);
        } while (! self::isProbablePrime($candidate));

        return $candidate;
    }

    /** Extended Euclidean algorithm: find x such that a*x = 1 (mod m). */
    public static function modInverse(GMP $a, GMP $m): GMP
    {
        [$oldR, $r] = [gmp_mod($a, $m), $m];
        [$oldS, $s] = [gmp_init(1), gmp_init(0)];

        while (gmp_cmp($r, 0) !== 0) {
            $quotient = gmp_div_q($oldR, $r);
            [$oldR, $r] = [$r, gmp_sub($oldR, gmp_mul($quotient, $r))];
            [$oldS, $s] = [$s, gmp_sub($oldS, gmp_mul($quotient, $s))];
        }

        if (gmp_cmp($oldR, 1) !== 0) {
            throw new InvalidArgumentException('Value has no modular inverse.');
        }

        return gmp_mod($oldS, $m);
    }

    // ------------------------------------------------------------ primitives

    private static function publicOp(GMP $m, array $key): GMP
    {
        return gmp_powm($m, gmp_init($key['e'], 16), gmp_init($key['n'], 16));
    }

    /** m = c^d mod n, computed with the Chinese Remainder Theorem (about 4x faster). */
    private static function privateOp(GMP $c, array $key): GMP
    {
        $p = gmp_init($key['p'], 16);
        $q = gmp_init($key['q'], 16);
        $m1 = gmp_powm($c, gmp_init($key['dp'], 16), $p);
        $m2 = gmp_powm($c, gmp_init($key['dq'], 16), $q);
        $h = gmp_mod(gmp_mul(gmp_init($key['qinv'], 16), gmp_sub($m1, $m2)), $p);

        return gmp_add($m2, gmp_mul($h, $q));
    }

    private static function modulusBytes(array $key): int
    {
        return intdiv(strlen(gmp_strval(gmp_init($key['n'], 16), 2)) + 7, 8);
    }

    private static function i2osp(GMP $x, int $length = 0): string
    {
        return str_pad(gmp_export($x), $length, "\0", STR_PAD_LEFT);
    }

    private static function mgf1(string $seed, int $length): string
    {
        $out = '';
        for ($counter = 0; strlen($out) < $length; $counter++) {
            $out .= hash(self::HASH, $seed.pack('N', $counter), true);
        }

        return substr($out, 0, $length);
    }

    // ------------------------------------------------------------------ OAEP

    public static function encrypt(string $message, array $publicKey): string
    {
        $k = self::modulusBytes($publicKey);
        $mLen = strlen($message);
        if ($mLen > $k - 2 * self::HLEN - 2) {
            throw new InvalidArgumentException('Message too long for RSA-OAEP.');
        }

        // DB = lHash || 00..00 || 01 || M
        $db = hash(self::HASH, '', true).str_repeat("\0", $k - $mLen - 2 * self::HLEN - 2)."\x01".$message;
        $seed = random_bytes(self::HLEN); // makes encryption randomised
        $maskedDb = $db ^ self::mgf1($seed, $k - self::HLEN - 1);
        $maskedSeed = $seed ^ self::mgf1($maskedDb, self::HLEN);

        $em = gmp_import("\0".$maskedSeed.$maskedDb);

        return self::i2osp(self::publicOp($em, $publicKey), $k);
    }

    public static function decrypt(string $cipher, array $privateKey): string
    {
        $k = self::modulusBytes($privateKey);
        $fail = new RuntimeException('RSA decryption failed.'); // one message for every cause

        if (strlen($cipher) !== $k) {
            throw $fail;
        }
        $c = gmp_import($cipher);
        if (gmp_cmp($c, gmp_init($privateKey['n'], 16)) >= 0) {
            throw $fail;
        }

        $em = self::i2osp(self::privateOp($c, $privateKey), $k);
        $maskedSeed = substr($em, 1, self::HLEN);
        $maskedDb = substr($em, 1 + self::HLEN);
        $seed = $maskedSeed ^ self::mgf1($maskedDb, self::HLEN);
        $db = $maskedDb ^ self::mgf1($seed, $k - self::HLEN - 1);

        $separator = strpos($db, "\x01", self::HLEN);
        $valid = $em[0] === "\0"
            && hash_equals(hash(self::HASH, '', true), substr($db, 0, self::HLEN))
            && $separator !== false
            && trim(substr($db, self::HLEN, $separator - self::HLEN), "\0") === '';

        if (! $valid) {
            throw $fail;
        }

        return substr($db, $separator + 1);
    }

    // ------------------------------------------------------------------- PSS

    public static function sign(string $message, array $privateKey): string
    {
        $emBits = strlen(gmp_strval(gmp_init($privateKey['n'], 16), 2)) - 1;
        $emLen = intdiv($emBits + 7, 8);

        $salt = random_bytes(self::HLEN);
        $h = hash(self::HASH, str_repeat("\0", 8).hash(self::HASH, $message, true).$salt, true);
        $db = str_repeat("\0", $emLen - 2 * self::HLEN - 2)."\x01".$salt;
        $maskedDb = $db ^ self::mgf1($h, $emLen - self::HLEN - 1);
        $maskedDb[0] = chr(ord($maskedDb[0]) & (0xFF >> (8 * $emLen - $emBits)));

        $em = gmp_import($maskedDb.$h."\xBC");

        return self::i2osp(self::privateOp($em, $privateKey), self::modulusBytes($privateKey));
    }

    public static function verify(string $message, string $signature, array $publicKey): bool
    {
        $k = self::modulusBytes($publicKey);
        $n = gmp_init($publicKey['n'], 16);
        if (strlen($signature) !== $k || gmp_cmp(gmp_import($signature), $n) >= 0) {
            return false;
        }

        $emBits = strlen(gmp_strval($n, 2)) - 1;
        $emLen = intdiv($emBits + 7, 8);
        $m = self::publicOp(gmp_import($signature), $publicKey);
        $em = self::i2osp($m, $emLen);
        if (strlen($em) !== $emLen || $em[$emLen - 1] !== "\xBC") {
            return false;
        }

        $maskedDb = substr($em, 0, $emLen - self::HLEN - 1);
        $h = substr($em, $emLen - self::HLEN - 1, self::HLEN);
        $db = $maskedDb ^ self::mgf1($h, strlen($maskedDb));
        $db[0] = chr(ord($db[0]) & (0xFF >> (8 * $emLen - $emBits)));

        $padding = $emLen - 2 * self::HLEN - 2;
        if (substr($db, 0, $padding + 1) !== str_repeat("\0", $padding)."\x01") {
            return false;
        }
        $salt = substr($db, -self::HLEN);

        return hash_equals($h, hash(self::HASH, str_repeat("\0", 8).hash(self::HASH, $message, true).$salt, true));
    }
}
