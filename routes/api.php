<?php

use App\Http\Controllers\Api\AuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->controller(AuthController::class)->group(function () {
    Route::middleware('throttle:60,1')->group(function () {
        Route::post('register', 'register');
        Route::post('login', 'login');
        Route::post('login/verify', 'verify');
        Route::post('password/forgot', 'forgotPassword');
        Route::post('password/reset', 'resetPassword');
    });

    // Jeton Bearer seulement : une session web ne donne pas accès à ces routes.
    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        Route::post('refresh', 'refresh');
        Route::post('logout', 'logout');
        Route::get('me', 'me');
    });
});
