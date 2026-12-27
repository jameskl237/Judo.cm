<?php

use App\Livewire\Identity;
use App\Services\Identity\AccountService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// Le portail public remplacera cette redirection.
Route::redirect('/', '/tableau-de-bord');

Route::middleware('guest')->group(function () {
    Route::get('/connexion', Identity\Login::class)->name('login');
    Route::get('/connexion/code', Identity\LoginCode::class)->name('login.code');
    Route::get('/inscription', Identity\Register::class)->name('register');
    Route::get('/mot-de-passe-oublie', Identity\ForgotPassword::class)->name('password.request');
    Route::get('/mot-de-passe/{challenge}', Identity\ResetPassword::class)->name('password.reset');
    Route::get('/invitation/{user}/{token}', Identity\AcceptInvitation::class)->name('invitation');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::view('/tableau-de-bord', 'dashboard')->name('dashboard');
    Route::get('/mon-compte', Identity\MyAccount::class)->name('account');
    Route::get('/mon-compte/donnees', fn (Request $request, AccountService $accounts) => response()->streamDownload(
        function () use ($request, $accounts) {
            echo json_encode($accounts->exportPersonalData($request->user()), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        },
        'judocm-mes-donnees.json',
        ['Content-Type' => 'application/json'],
    ))->name('account.data');

    Route::middleware('can:manage-accounts')->group(function () {
        Route::get('/comptes', Identity\Accounts::class)->name('accounts');
        Route::get('/comptes/inviter', Identity\InviteAccount::class)->name('accounts.invite');
    });

    Route::post('/deconnexion', function (Request $request) {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    })->name('logout');
});
