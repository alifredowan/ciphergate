<?php

use Illuminate\Support\Facades\Route;

// Every non-API URL returns the built React app (frontend/ -> public/spa).
Route::get('/{any?}', function () {
    $index = public_path('spa/index.html');
    abort_unless(is_file($index), 503, 'Build the frontend first: cd frontend; npm run build');

    return response(file_get_contents($index))->header('Content-Type', 'text/html; charset=utf-8');
})->where('any', '^(?!api|sanctum|up).*$');
