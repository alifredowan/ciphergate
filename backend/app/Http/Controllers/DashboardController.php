<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use App\Services\XRay;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request, XRay $xray)
    {
        $q = (string) ($request->validate(['q' => 'nullable|string|max:60'])['q'] ?? '');
        $user = $request->user();

        // Search: values are bound parameters; LIKE wildcards are escaped.
        $like = '%'.strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $search = fn ($query, array $columns) => $q === '' ? $query : $query->where(function ($w) use ($columns, $like) {
            foreach ($columns as $column) {
                $name = $w->getQuery()->getGrammar()->wrap($column);
                $w->orWhereRaw("LOWER({$name}) LIKE LOWER(?) ESCAPE '!'", [$like]);
            }
        });

        $failures = $user->loginEvents()->where('result', '!=', 'success')->where('created_at', '>', now()->subDay())->count();
        $checks = [
            ['label' => 'Two-factor authentication on', 'points' => 30, 'ok' => $user->totp_enabled],
            ['label' => 'Recovery key issued', 'points' => 20, 'ok' => $user->private_key_recovery !== ''],
            ['label' => 'Password changed within 90 days', 'points' => 20, 'ok' => (bool) $user->password_changed_at?->gt(now()->subDays(90))],
            ['label' => 'No failed sign-ins in 24 hours', 'points' => 15, 'ok' => $failures === 0],
            ['label' => 'Three or fewer trusted devices', 'points' => 15, 'ok' => $user->devices()->count() <= 3],
        ];

        if ($q !== '') {
            $xray->add('Parameterised search', "SQL: ... LIKE ?   bound value: {$like}");
        }

        return [
            'score' => array_sum(array_column(array_filter($checks, fn ($c) => $c['ok']), 'points')),
            'checks' => $checks,
            'stats' => [
                'vault' => $user->vaultItems()->count(),
                'devices' => $user->devices()->count(),
                'failures' => $failures,
            ],
            'events' => $search($user->loginEvents()->latest('id'), ['result', 'device', 'ip'])->limit(20)->get(),
            'devices' => $search($user->devices()->latest('last_seen_at'), ['label', 'ip'])->get(),
            'items' => $search($user->vaultItems()->latest('id'), ['title', 'filename'])->limit(20)->get(),
        ];
    }

    public function forgetDevice(Request $request, int $id, Audit $audit)
    {
        $request->user()->devices()->findOrFail($id)->delete();
        $audit->record('device_removed', $request->user()->id);

        return ['ok' => true];
    }
}
