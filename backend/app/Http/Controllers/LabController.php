<?php

namespace App\Http\Controllers;

use App\Models\DemoMail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Classroom demonstrations. These routes exist only when CIPHERGATE_DEMO=true. */
class LabController extends Controller
{
    /**
     * The unsafe query is only SHOWN as text, never executed. The safe,
     * parameterised query is really run.
     */
    public function sqlInjection(Request $request)
    {
        $input = $request->validate(['input' => 'required|string|max:100'])['input'];

        DB::enableQueryLog();
        $matches = User::where('username', $input)->count();
        $log = collect(DB::getQueryLog())->last();
        DB::disableQueryLog();

        return [
            'unsafe_sql' => "SELECT * FROM users WHERE username = '{$input}'",
            'safe_sql' => $log['query'],
            'bindings' => $log['bindings'],
            'matches' => $matches,
        ];
    }

    /** A harmless state-changing route for the CSRF demonstration. */
    public function transfer()
    {
        return ['message' => 'Request accepted: the CSRF token was valid.'];
    }

    public function mailbox()
    {
        return ['mails' => DemoMail::latest('id')->limit(20)->get()];
    }
}
