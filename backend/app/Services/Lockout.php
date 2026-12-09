<?php

namespace App\Services;

use App\Models\Throttle;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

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
        [$attemptsLeft, $seconds] = DB::transaction(function () use ($key) {
            Throttle::upsert([['key' => $key]], ['key'], ['key']);
            $row = Throttle::where('key', $key)->lockForUpdate()->firstOrFail();

            if ($row->locked_until?->isFuture()) {
                return [0, (int) ceil(now()->diffInSeconds($row->locked_until))];
            }

            $row->attempts++;
            if ($row->attempts < self::MAX_ATTEMPTS) {
                $row->save();

                return [self::MAX_ATTEMPTS - $row->attempts, 0];
            }

            $level = min($row->level, 4);
            $seconds = min(60 * (2 ** $level), 900);
            $row->fill(['attempts' => 0, 'level' => min($level + 1, 4), 'locked_until' => now()->addSeconds($seconds)])->save();

            return [0, $seconds];
        }, 3);

        if ($seconds > 0) {
            $this->reject($seconds);
        }

        throw new HttpResponseException(response()->json([
            'message' => $message,
            'attempts_left' => $attemptsLeft,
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
