<?php

namespace App\Http\Controllers;

use App\Crypto\Cipher;
use App\Services\Audit;
use App\Services\Lockout;
use App\Services\XRay;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** The Cipher Tool (encrypt/decrypt with a key k) and the Hash Tool. */
class ToolController extends Controller
{
    private const MAX_KB = 2048;
    public const ALGORITHMS = ['sha256' => 'SHA-256', 'sha512' => 'SHA-512', 'sha3-256' => 'SHA3-256', 'md5' => 'MD5 (broken, for comparison only)'];

    public function encrypt(Request $request, Audit $audit, XRay $xray)
    {
        $data = $request->validate([
            'key' => 'required|string|min:8|max:128',
            'text' => $request->hasFile('file') ? 'nullable|string|max:100000' : 'present|string|min:1|max:100000',
            'file' => 'nullable|file|max:'.self::MAX_KB,
        ]);

        $file = $request->file('file');
        $meta = $file
            ? ['kind' => 'file', 'name' => substr(preg_replace('/[^\w.\- ]/u', '_', $file->getClientOriginalName()), -150), 'mime' => substr((string) $file->getMimeType(), 0, 100)]
            : ['kind' => 'text'];
        $blob = Cipher::encrypt($file ? $file->get() : $data['text'], $data['key'], $meta);

        $xray->add('Key k stretched with PBKDF2-SHA256 (210,000 rounds)', 'Random 16-byte salt per encryption');
        $xray->add('Mixed with the application secret (HKDF)', 'Decryption requires key k and the installation secret');
        $xray->add('AES-256-GCM encryption', strlen($blob).' bytes, format CGV1');
        $audit->record('cipher_encrypt', $request->user()->id, $meta['kind']);

        if ($file) {
            return ['kind' => 'file', 'filename' => $meta['name'].'.cgv', 'content' => base64_encode($blob), 'size' => strlen($blob)];
        }

        return ['kind' => 'text', 'output' => Cipher::toText($blob), 'size' => strlen($blob)];
    }

    public function decrypt(Request $request, Lockout $lockout, Audit $audit, XRay $xray)
    {
        $data = $request->validate([
            'key' => 'required|string|max:128',
            'text' => 'required_without:file|nullable|string|max:550000',
            'file' => 'nullable|file|max:'.(self::MAX_KB * 2),
        ]);
        $guard = "cipher:{$request->user()->id}";
        $lockout->ensureNotLocked($guard);

        try {
            $blob = $request->file('file') ? $request->file('file')->get() : Cipher::fromText($data['text']);
            $result = Cipher::decrypt($blob, $data['key']);
        } catch (RuntimeException $e) {
            $audit->record('cipher_decrypt_failed', $request->user()->id);
            $lockout->fail($guard, $e->getMessage());
        }
        $lockout->clear($guard);

        $xray->add('Key derived and GCM tag verified', 'Right key and unchanged data');
        $audit->record('cipher_decrypt', $request->user()->id, $result['meta']['kind'] ?? '');

        if (($result['meta']['kind'] ?? '') === 'file') {
            return ['kind' => 'file', 'filename' => $result['meta']['name'], 'mime' => $result['meta']['mime'], 'content' => base64_encode($result['data'])];
        }

        return ['kind' => 'text', 'output' => $result['data']];
    }

    public function hash(Request $request, XRay $xray)
    {
        $data = $request->validate([
            'text' => $request->hasFile('file') ? 'nullable|string|max:100000' : 'present|string|min:1|max:100000',
            'file' => 'nullable|file|max:'.(self::MAX_KB * 5),
            'expected' => 'nullable|string|max:200',
            'algo' => ['nullable', Rule::in(array_keys(self::ALGORITHMS))],
        ]);

        $file = $request->file('file');
        $hashes = [];
        foreach (self::ALGORITHMS as $algo => $label) {
            $hashes[] = [
                'algo' => $algo,
                'label' => $label,
                'bits' => strlen(hash($algo, '')) * 4,
                'hash' => $file ? hash_file($algo, $file->getRealPath()) : hash($algo, $data['text']),
            ];
        }

        $match = null;
        if (! empty($data['expected'])) {
            $expected = strtolower(trim($data['expected']));
            $match = collect($hashes)->first(fn ($h) => hash_equals($h['hash'], $expected))['algo'] ?? false;
        }

        $xray->add('One-way hash computed', ($file ? 'file' : 'text').' hashed with '.count($hashes).' algorithms');

        return ['hashes' => $hashes, 'match' => $match, 'source' => $file ? $file->getClientOriginalName() : 'text'];
    }
}
