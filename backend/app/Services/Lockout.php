<?php

namespace App\Services;

use App\Models\Throttle;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Locks a key after 3 failures. The wait doubles on each further lock
 * (60 s, 120 s, 240 s ... up to 15 min).
 */
class Lockout
{
    public const MAX_ATTEMPTS = 3;

    public function ensureNotLocked(string $key): void
    {
        $row = Throttle::where('key', $key)->first();
        if ($row?->locked_until?->isFuture()) {
            $this->reject((int) ceil(now()->diffInSeconds($row->locked_until)));
        }
    }

    /** Register a failure and abort with a suitable response. */
    public function fail(string $key, string $message): never
    {
        $row = Throttle::firstOrCreate(['key' => $key]);
        $row->attempts++;

        if ($row->attempts >= self::MAX_ATTEMPTS) {
            $seconds = min(60 * (2 ** $row->level), 900);
            $row->fill(['attempts' => 0, 'level' => $row->level + 1, 'locked_until' => now()->addSeconds($seconds)])->save();
            $this->reject($seconds);
        }
        $row->save();

        throw new HttpResponseException(response()->json([
            'message' => $message,
            'attempts_left' => self::MAX_ATTEMPTS - $row->attempts,
        ], 422));
    }

    public function clear(string $key): void
    {
        Throttle::where('key', $key)->delete();
    }

    private function reject(int $seconds): never
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Too many failed attempts. Temporarily locked.',
            'locked_seconds' => $seconds,
        ], 429));
    }
}
