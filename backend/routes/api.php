<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LabController;
use App\Http\Controllers\RecoveryController;
use App\Http\Controllers\ToolController;
use App\Http\Controllers\VaultController;
use Illuminate\Support\Facades\Route;

Route::get('/public-key', [AuthController::class, 'publicKey']);
Route::get('/me', [AuthController::class, 'me']);

// Per-IP rate limit on top of the per-account lockout
Route::middleware('throttle:30,1')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/otp', [AuthController::class, 'verifyOtp']);
    Route::post('/recovery/request', [RecoveryController::class, 'request']);
    Route::post('/recovery/reset', [RecoveryController::class, 'reset']);
});

Route::middleware('auth:web')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::delete('/devices/{id}', [DashboardController::class, 'forgetDevice'])->whereNumber('id');

    Route::get('/vault', [VaultController::class, 'index']);
    Route::post('/vault', [VaultController::class, 'store']);
    Route::get('/vault/{id}', [VaultController::class, 'show'])->whereNumber('id');
    Route::post('/vault/{id}/decrypt', [VaultController::class, 'decrypt'])->whereNumber('id');
    Route::delete('/vault/{id}', [VaultController::class, 'destroy'])->whereNumber('id');

    Route::post('/tools/encrypt', [ToolController::class, 'encrypt']);
    Route::post('/tools/decrypt', [ToolController::class, 'decrypt']);
    Route::post('/tools/hash', [ToolController::class, 'hash']);

    Route::middleware('can:admin')->prefix('admin')->group(function () {
        Route::get('/users', [AdminController::class, 'users']);
        Route::post('/users/{user}/unlock', [AdminController::class, 'unlock']);
        Route::get('/audit', [AdminController::class, 'audit']);
        Route::post('/audit/verify', [AdminController::class, 'verify']);
    });
});

if (config('ciphergate.demo')) {
    Route::prefix('lab')->middleware('throttle:60,1')->group(function () {
        Route::post('/sqli', [LabController::class, 'sqlInjection']);
        Route::post('/transfer', [LabController::class, 'transfer']);
        Route::get('/mailbox', [LabController::class, 'mailbox'])->middleware(['auth:web', 'can:admin']);
    });
}
