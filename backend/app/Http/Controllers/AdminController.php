<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Throttle;
use App\Models\User;
use App\Services\Audit;
use App\Services\Lockout;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    public function users(Request $request)
    {
        $q = (string) ($request->validate(['q' => 'nullable|string|max:60'])['q'] ?? '');
        $like = '%'.addcslashes($q, '%_\\').'%';

        $users = User::query()
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->whereLike('username', $like)->orWhereLike('email', $like)->orWhereLike('name', $like)))
            ->withCount(['vaultItems', 'devices'])->orderBy('id')->limit(100)->get();

        $locked = Throttle::where('locked_until', '>', now())->pluck('key');

        return ['users' => $users->map(fn (User $u) => [
            ...$u->only('id', 'name', 'username', 'email', 'role', 'vault_items_count', 'devices_count'),
            'locked' => $locked->intersect($this->keys($u))->isNotEmpty(),
        ])];
    }

    public function unlock(User $user, Request $request, Lockout $lockout, Audit $audit)
    {
        foreach ($this->keys($user) as $key) {
            $lockout->clear($key);
        }
        $audit->record('admin_unlock', $request->user()->id, $user->username);

        return ['ok' => true];
    }

    public function audit()
    {
        return ['entries' => AuditLog::latest('id')->limit(50)->get()];
    }

    public function verify(Request $request, Audit $audit)
    {
        $data = $request->validate(['tamper_id' => 'nullable|integer']);

        return $audit->verify(isset($data['tamper_id']) ? (int) $data['tamper_id'] : null);
    }

    private function keys(User $u): array
    {
        return ["login:{$u->username}", "otp:{$u->id}", "unlock:{$u->id}", "reset:{$u->email}"];
    }
}
