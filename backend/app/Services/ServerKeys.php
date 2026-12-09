<?php

namespace App\Services;

use App\Crypto\Rsa;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

/**
 * The server's two RSA key pairs: "transport" (browser encrypts passwords to
 * it) and "audit" (signs the audit log). Stored encrypted with APP_KEY.
 */
class ServerKeys
{
    public function get(string $name): array
    {
        $path = "keys/{$name}.key";

        return Cache::lock("key:{$name}", 30)->block(30, function () use ($path) {
            if (! Storage::disk('local')->exists($path)) {
                Storage::disk('local')->put($path, Crypt::encryptString(json_encode(Rsa::generate(2048))));
            }

            return json_decode(Crypt::decryptString(Storage::disk('local')->get($path)), true);
        });
    }
}
