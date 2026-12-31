<?php

use App\Http\Controllers\Api\AthleteController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ClubController;
use App\Http\Controllers\Api\DrawController;
use App\Http\Controllers\Api\EntryController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\LearningContentController;
use App\Http\Controllers\Api\LicenceController;
use App\Http\Controllers\Api\PaymentWebhookController;
use App\Http\Controllers\Api\RankingController;
use App\Http\Controllers\Api\ResultsController;
use App\Http\Controllers\Api\ScheduleController;
use App\Http\Controllers\Api\TransferController;
use App\Http\Controllers\Api\VideoController;
use App\Http\Controllers\Api\VideoServerController;
use App\Http\Controllers\Api\VideoStreamController;
use App\Http\Controllers\DeskController;
use App\Http\Controllers\VideoUploadController;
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

// Serveur vidéo : clé d'une caméra, image reçue ou coupée.
Route::controller(VideoServerController::class)->prefix('video-server')->group(function () {
    Route::post('auth', 'authorizeCamera');
    Route::post('signal', 'signal');
});

// Liste publique ; les coordonnées du responsable ne sortent que pour la fédération.
Route::get('clubs', [ClubController::class, 'index'])->middleware('throttle:60,1');

// Recherche et fiche publiques ; les données personnelles ne sortent que pour le club et la fédération.
Route::middleware('throttle:60,1')->group(function () {
    Route::get('athletes', [AthleteController::class, 'index']);
    Route::get('athletes/{athlete}', [AthleteController::class, 'show']);
    Route::get('athletes/{athlete}/results', [AthleteController::class, 'results']);
    Route::get('rankings', [RankingController::class, 'athletes']);
    Route::get('rankings/medals', [RankingController::class, 'medals']);
    Route::get('videos', [VideoController::class, 'index']);
    Route::get('videos/{video}', [VideoController::class, 'show']);
    Route::get('contents', [LearningContentController::class, 'index']);
    Route::get('contents/{content}', [LearningContentController::class, 'show']);
    Route::get('events', [EventController::class, 'index']);
    Route::get('events/{event}', [EventController::class, 'show'])->name('api.events.show');
    Route::get('competitions/{event}/draws', [DrawController::class, 'index']);
    Route::get('competitions/{event}/schedule', [ScheduleController::class, 'show']);
    Route::get('competitions/{event}/results', [ResultsController::class, 'show']);
    Route::get('competitions/{event}/streams', [VideoStreamController::class, 'index']);
});

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::post('clubs', [ClubController::class, 'store']);
    Route::patch('clubs/{club}', [ClubController::class, 'update']);
    Route::post('athletes', [AthleteController::class, 'store']);
    Route::patch('athletes/{athlete}', [AthleteController::class, 'update']);
    Route::post('athletes/{athlete}/photo', [AthleteController::class, 'photo']);

    Route::get('transfers', [TransferController::class, 'index']);
    Route::post('transfers', [TransferController::class, 'store']);
    Route::patch('transfers/{transfer}', [TransferController::class, 'update']);
    Route::post('events', [EventController::class, 'store']);
    Route::patch('events/{event}', [EventController::class, 'update']);
    Route::get('events/{event}/entries', [EntryController::class, 'index']);
    Route::post('events/{event}/entries', [EntryController::class, 'store']);
    Route::post('events/{event}/entries/payment', [EntryController::class, 'payAll'])->middleware('throttle:20,1');
    Route::post('events/{event}/weigh-ins', [EntryController::class, 'weigh'])->middleware('throttle:300,1');
    Route::put('events/{event}/category-change', [EventController::class, 'categoryChange']);
    Route::post('entries/{entry}/payment', [EntryController::class, 'pay'])->middleware('throttle:20,1');
    Route::patch('entries/{entry}', [EntryController::class, 'update']);
    Route::delete('entries/{entry}', [EntryController::class, 'destroy']);

    Route::put('competitions/{event}/draw-settings', [DrawController::class, 'configure']);
    Route::post('competitions/{event}/draws', [DrawController::class, 'store']);
    Route::post('draws/{draw}/publish', [DrawController::class, 'publish']);
    Route::post('draws/{draw}/withdraw', [DrawController::class, 'withdraw']);

    Route::put('competitions/{event}/contest-settings', [ScheduleController::class, 'configure']);
    Route::post('competitions/{event}/schedule', [ScheduleController::class, 'store']);
    Route::post('competitions/{event}/referees', [ScheduleController::class, 'completeReferees']);
    Route::put('contests/{contest}/referees', [ScheduleController::class, 'assignReferee']);
    Route::post('contests/{contest}/call', [ScheduleController::class, 'call']);
    Route::delete('contests/{contest}/call', [ScheduleController::class, 'cancelCall']);
    Route::patch('contests/{contest}', [ScheduleController::class, 'move']);
    Route::get('contests/{contest}/actions', [DeskController::class, 'show']);
    Route::post('contests/{contest}/actions', [DeskController::class, 'store']);
    Route::post('contests/{contest}/confirm', [DeskController::class, 'confirm']);
    Route::post('contests/{contest}/corrections', [DeskController::class, 'correct']);
    Route::post('contests/{contest}/reopen', [DeskController::class, 'reopen']);

    Route::post('contests/{contest}/video', [VideoUploadController::class, 'store']);
    Route::post('video-uploads/{upload}', [VideoUploadController::class, 'append'])->middleware('throttle:1200,1');
    Route::delete('videos/{video}', [VideoController::class, 'destroy']);
    Route::get('licences', [LicenceController::class, 'index']);
    Route::post('licences', [LicenceController::class, 'store']);
    Route::patch('licences/{licence}', [LicenceController::class, 'update']);
    Route::post('licences/{licence}/payment', [LicenceController::class, 'pay'])->middleware('throttle:20,1');
});

// Appelé par l'agrégateur : la signature du message remplace la connexion.
Route::post('payments/webhook', PaymentWebhookController::class)->middleware('throttle:300,1');
