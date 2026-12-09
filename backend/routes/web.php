<?php

use Illuminate\Support\Facades\Route;

$spa = function () {
    $index = public_path('spa/index.html');
    abort_unless(is_file($index), 503, 'Build the frontend first: cd frontend; npm run build');

    return response(file_get_contents($index))->header('Content-Type', 'text/html; charset=utf-8');
};

Route::get('/{page}', $spa)->whereIn('page', ['dashboard', 'vault', 'cipher', 'hash'])
    ->middleware('auth:web');
Route::get('/{restricted}', $spa)->whereIn('restricted', ['admin', 'mailbox'])
    ->middleware(['auth:web', 'can:admin']);
Route::get('/{any?}', $spa)->where('any', '^(?!api|sanctum|up).*$');
