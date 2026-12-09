<?php

namespace App\Http\Controllers;

use App\Crypto\Envelope;
use App\Crypto\Rsa;
use App\Services\Audit;
use App\Services\Lockout;
use App\Services\Passwords;
use App\Services\XRay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Hybrid encryption: a fresh AES-256 key encrypts the data and the user's RSA
 * public key encrypts that AES key. Every query is scoped to the signed-in
 * user, so changing an id in the URL gives 404.
 */
class VaultController extends Controller
{
    private const MAX_KB = 2048;

    public function index(Request $request)
    {
        return ['items' => $request->user()->vaultItems()->latest('id')->get()];
    }

    public function store(Request $request, Audit $audit, XRay $xray)
    {
        $data = $request->validate([
            'title' => 'required|string|max:120',
            'text' => 'required_without:file|nullable|string|max:100000',
            'file' => 'nullable|file|max:'.self::MAX_KB,
        ]);

        $file = $request->file('file');
        $plain = $file ? $file->get() : $data['text'];

        $aesKey = random_bytes(32);
        $ciphertext = Envelope::seal($plain, $aesKey);
        $wrapped = base64_encode(Rsa::encrypt($aesKey, $request->user()->public_key));

        $item = $request->user()->vaultItems()->create([
            'title' => $data['title'],
            'filename' => $file ? substr(preg_replace('/[^\w.\- ]/u', '_', $file->getClientOriginalName()), -150) : null,
            'mime' => $file ? substr((string) $file->getMimeType(), 0, 100) : 'text/plain',
            'size' => strlen($plain),
            'wrapped_key' => $wrapped,
            'ciphertext' => $ciphertext,
        ]);

        $xray->add('Data encrypted with a one-off AES-256-GCM key', XRay::short($ciphertext, 64));
        $xray->add('AES key encrypted with your RSA public key', XRay::short($wrapped, 64));
        $audit->record('vault_encrypt', $request->user()->id, $item->title);

        return response()->json(['item' => $item], 201);
    }

    /** What an attacker who stole the database would see. */
    public function show(Request $request, int $id)
    {
        $item = $request->user()->vaultItems()->findOrFail($id);

        return [
            'item' => $item,
            'wrapped_key' => $item->wrapped_key,
            'ciphertext_preview' => substr($item->ciphertext, 0, 600),
        ];
    }

    public function decrypt(Request $request, int $id, Passwords $passwords, Lockout $lockout, Audit $audit, XRay $xray)
    {
        $data = $request->validate(['password_cipher' => 'required|string|max:600']);
        $user = $request->user();
        $item = $user->vaultItems()->findOrFail($id);

        $key = "unlock:{$user->id}";
        $lockout->ensureNotLocked($key);
        $password = $passwords->reveal($data['password_cipher']);
        if (! Hash::check($password, $user->password)) {
            $lockout->fail($key, 'Wrong password: the private key stays locked.');
        }
        $lockout->clear($key);

        $privateKey = Envelope::unwrapWithSecret($user->private_key, $password);
        $aesKey = Rsa::decrypt(base64_decode($item->wrapped_key), $privateKey);
        $plain = Envelope::open($item->ciphertext, $aesKey);

        $xray->add('RSA private key unlocked with your password', 'Held in memory for this request only');
        $xray->add('AES key recovered with RSA-OAEP, data decrypted', "{$item->size} bytes, integrity tag verified");
        $audit->record('vault_decrypt', $user->id, $item->title);

        return ['content' => base64_encode($plain), 'mime' => $item->mime, 'filename' => $item->filename];
    }

    public function destroy(Request $request, int $id, Audit $audit)
    {
        $item = $request->user()->vaultItems()->findOrFail($id);
        $item->delete();
        $audit->record('vault_delete', $request->user()->id, $item->title);

        return ['ok' => true];
    }
}
