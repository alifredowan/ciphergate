<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;

Artisan::command('ciphergate:make-admin {username}', function (string $username) {
    $user = User::where('username', strtolower($username))->first();
    if (! $user) {
        $this->error('No such user. Register in the web app first.');

        return 1;
    }
    $user->forceFill(['role' => 'admin'])->save();
    $this->info("{$user->username} is now an administrator.");
})->purpose('Give a registered user the admin role');