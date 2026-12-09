<?php

namespace Tests\Unit;

use App\Crypto\Envelope;
use App\Crypto\Rsa;
use App\Crypto\Totp;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class CryptoTest extends TestCase
{
    private static array $key;

    public static function setUpBeforeClass(): void
    {
        self::$key = Rsa::generate(2048);
    }

    public function test_miller_rabin_classifies_numbers(): void
    {
        foreach ([2, 97, 7919, 104729] as $prime) {
            $this->assertTrue(Rsa::isProbablePrime(gmp_init($prime)), "$prime");
        }
        // 561 and 41041 are Carmichael numbers, which fool the Fermat test
        foreach ([1, 561, 41041, 10403] as $composite) {
            $this->assertFalse(Rsa::isProbablePrime(gmp_init($composite)), "$composite");
        }
    }

    public function test_key_satisfies_rsa_identities(): void
    {
        [$n, $e, $d, $p, $q] = array_map(fn ($k) => gmp_init(self::$key[$k], 16), ['n', 'e', 'd', 'p', 'q']);

        $this->assertSame(2048, strlen(gmp_strval($n, 2)));
        $this->assertSame(0, gmp_cmp($n, gmp_mul($p, $q)));
        $phi = gmp_mul(gmp_sub($p, 1), gmp_sub($q, 1));
        $this->assertSame('1', gmp_strval(gmp_mod(gmp_mul($e, $d), $phi)));
    }

    public function test_oaep_round_trip_is_randomised(): void
    {
        $public = Rsa::publicPart(self::$key);
        $first = Rsa::encrypt('secret message', $public);

        $this->assertNotSame($first, Rsa::encrypt('secret message', $public));
        $this->assertSame('secret message', Rsa::decrypt($first, self::$key));
    }

    public function test_tampered_ciphertext_is_rejected(): void
    {
        $cipher = Rsa::encrypt('secret', Rsa::publicPart(self::$key));
        $cipher[100] = $cipher[100] ^ "\x01";

        $this->expectException(RuntimeException::class);
        Rsa::decrypt($cipher, self::$key);
    }

    /** Our implementation must agree with Node's OpenSSL-based crypto, the reference. */
    public function test_interoperates_with_node_crypto(): void
    {
        $jwk = ['kty' => 'RSA'];
        foreach (['n', 'e', 'd', 'p', 'q', 'dp', 'dq', 'qinv'] as $part) {
            $jwk[$part === 'qinv' ? 'qi' : $part] = rtrim(strtr(base64_encode(gmp_export(gmp_init(self::$key[$part], 16))), '+/', '-_'), '=');
        }
        $script = <<<'JS'
            const c = require('crypto');
            const i = JSON.parse(require('fs').readFileSync(0));
            const key = c.createPrivateKey({ key: i.jwk, format: 'jwk' });
            const opts = { key, padding: c.constants.RSA_PKCS1_OAEP_PADDING, oaepHash: 'sha256' };
            console.log(JSON.stringify({
              plain: c.privateDecrypt(opts, Buffer.from(i.cipher, 'base64')).toString(),
              cipher: c.publicEncrypt(opts, Buffer.from('from node')).toString('base64'),
              verified: c.verify('sha256', Buffer.from('signed'), { key, padding: c.constants.RSA_PKCS1_PSS_PADDING, saltLength: 32 }, Buffer.from(i.signature, 'base64')),
            }));
        JS;
        $process = proc_open(['node', '-e', $script], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        fwrite($pipes[0], json_encode([
            'jwk' => $jwk,
            'cipher' => base64_encode(Rsa::encrypt('from us', self::$key)),
            'signature' => base64_encode(Rsa::sign('signed', self::$key)),
        ]));
        fclose($pipes[0]);
        $result = json_decode(stream_get_contents($pipes[1]), true);
        $errors = stream_get_contents($pipes[2]);
        proc_close($process);

        $this->assertNotNull($result, $errors);
        $this->assertSame('from us', $result['plain']);
        $this->assertTrue($result['verified']);
        $this->assertSame('from node', Rsa::decrypt(base64_decode($result['cipher']), self::$key));
    }

    public function test_signature_detects_changes(): void
    {
        $signature = Rsa::sign('pay 10', self::$key);

        $this->assertTrue(Rsa::verify('pay 10', $signature, self::$key));
        $this->assertFalse(Rsa::verify('pay 1000', $signature, self::$key));
    }

    public function test_totp_matches_rfc_6238_vector(): void
    {
        $secret = Totp::base32Encode('12345678901234567890');

        $this->assertSame('287082', Totp::code($secret, intdiv(59, 30)));
        $this->assertNull(Totp::verify($secret, '287082', 1, 59), 'used codes cannot be replayed');
    }

    public function test_private_key_wrapping(): void
    {
        $wrapped = Envelope::wrapWithSecret(self::$key, 'Correct-Horse-9');
        $this->assertSame(self::$key, Envelope::unwrapWithSecret($wrapped, 'Correct-Horse-9'));

        $this->expectException(RuntimeException::class);
        Envelope::unwrapWithSecret($wrapped, 'wrong');
    }
}
