<?php

use App\Http\Controllers\Api\AthleteController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ClubController;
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

// Liste publique ; les coordonnées du responsable ne sortent que pour la fédération.
Route::get('clubs', [ClubController::class, 'index'])->middleware('throttle:60,1');

// Recherche et fiche publiques ; les données personnelles ne sortent que pour le club et la fédération.
Route::middleware('throttle:60,1')->group(function () {
    Route::get('athletes', [AthleteController::class, 'index']);
    Route::get('athletes/{athlete}', [AthleteController::class, 'show']);
});

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::post('clubs', [ClubController::class, 'store']);
    Route::patch('clubs/{club}', [ClubController::class, 'update']);
    Route::post('athletes', [AthleteController::class, 'store']);
    Route::patch('athletes/{athlete}', [AthleteController::class, 'update']);
});
