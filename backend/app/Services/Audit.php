<?php

namespace App\Services;

use App\Crypto\Rsa;
use App\Models\AuditLog;
use Illuminate\Support\Facades\Cache;

/**
 * Tamper-evident log: each entry stores the hash of the previous one
 * (a hash chain) and an RSA-PSS signature over its own hash.
 */
class Audit
{
    private const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    public function __construct(private ServerKeys $keys, private XRay $xray) {}

    public function record(string $action, ?int $userId = null, string $details = ''): void
    {
        $key = $this->keys->get('audit');

        Cache::lock('audit-chain', 10)->block(10, function () use ($action, $userId, $details, $key) {
            $entry = [
                'action' => $action,
                'user_id' => $userId,
                'ip' => (string) request()->ip(),
                'details' => $details,
                'stamp' => now()->toIso8601String(),
                'prev_hash' => AuditLog::latest('id')->value('hash') ?? self::GENESIS,
            ];
            $entry['hash'] = $this->hash($entry);
            $entry['signature'] = base64_encode(Rsa::sign($entry['hash'], $key));
            AuditLog::create($entry);
            $this->xray->add('Audit entry signed with RSA-PSS', "{$action} | hash ".XRay::short($entry['hash'], 24));
        });
    }

    private function hash(array $e): string
    {
        return hash('sha256', json_encode([
            $e['action'], $e['user_id'] === null ? null : (int) $e['user_id'],
            $e['ip'], (string) $e['details'], $e['stamp'], $e['prev_hash'],
        ]));
    }

    /**
     * Verify the whole chain. $tamperId alters one entry IN MEMORY only, to
     * demonstrate detection without damaging the real log.
     */
    public function verify(?int $tamperId = null): array
    {
        $public = Rsa::publicPart($this->keys->get('audit'));
        $previous = self::GENESIS;
        $broken = [];
        $count = 0;

        foreach (AuditLog::orderBy('id')->lazy() as $log) {
            $entry = $log->getAttributes();
            if ($log->id === $tamperId) {
                $entry['details'] .= ' (edited by attacker)';
            }
            $reasons = [];
            if ($entry['prev_hash'] !== $previous) {
                $reasons[] = 'chain link broken';
            }
            if (! hash_equals($this->hash($entry), $entry['hash'])) {
                $reasons[] = 'content does not match hash';
            }
            if (! Rsa::verify($entry['hash'], base64_decode($entry['signature']), $public)) {
                $reasons[] = 'RSA signature invalid';
            }
            if ($reasons) {
                $broken[] = ['id' => $log->id, 'reasons' => $reasons];
            }
            $previous = $entry['hash'];
            $count++;
        }

        return ['checked' => $count, 'intact' => $broken === [], 'broken' => $broken];
    }
}
