<?php

use App\Enums\PaymentStatus;
use App\Http\Controllers\AccreditationController;
use App\Http\Controllers\CandidateDocumentController;
use App\Http\Controllers\DeskController;
use App\Http\Controllers\DiplomaController;
use App\Http\Controllers\DrawPrintController;
use App\Http\Controllers\ExamVideoController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\LearningContentController;
use App\Http\Controllers\LicenceCardController;
use App\Http\Controllers\ProductVideoController;
use App\Http\Controllers\RankingPrintController;
use App\Http\Controllers\ResultsPrintController;
use App\Http\Controllers\VideoFileController;
use App\Http\Controllers\VideoUploadController;
use App\Livewire\Academy;
use App\Livewire\Athletes;
use App\Livewire\Competition;
use App\Livewire\Events;
use App\Livewire\Federation;
use App\Livewire\Identity;
use App\Livewire\Licences;
use App\Livewire\Media;
use App\Livewire\Search;
use App\Livewire\Shop;
use App\Models\Payment;
use App\Services\Federation\SettingsService;
use App\Services\Identity\AccountService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// Accueil public, avec ou sans compte.
Route::get('/', fn (SettingsService $settings) => view('home', ['season' => $settings->currentSeason()]))->middleware('throttle:60,1')->name('home');

// Choix de la langue, depuis chaque page.
Route::post('/langue', LanguageController::class)->middleware('throttle:60,1')->name('language');

// Portail public : recherche et fiche d'un judoka (ATH-03, ATH-10).
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/judokas', Athletes\PublicSearch::class)->name('judokas');
    Route::get('/judokas/{athlete}', Athletes\PublicProfile::class)->name('judokas.show');
});

// Vidéos des combats. Pas de limite : une lecture demande beaucoup de petites parties.
Route::get('/videos/fichiers/{name}', VideoFileController::class)->where('name', '\w+\.\w+');

// Académie (ACA-01 à ACA-03) : contenus techniques. Le fichier n'a pas de limite, une lecture demande beaucoup de petites parties.
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/academie', Academy\Contents::class)->name('academy');
    Route::get('/academie/contenus/{content}', Academy\ContentShow::class)->name('academy.show');
    Route::get('/videos-de-passage/{video}', Academy\ExamVideoShow::class)->name('dan.video');
});
Route::get('/academie/contenus/{content}/fichier', [LearningContentController::class, 'show'])->name('academy.file');
Route::get('/videos-de-passage/{video}/fichier', [ExamVideoController::class, 'show'])->name('dan.video.file');

// Boutique (BOU-01, BOU-08) : on choisit sans compte, on se connecte pour commander.
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/boutique', Shop\Catalogue::class)->name('shop');
    Route::get('/boutique/panier', Shop\Cart::class)->name('shop.cart');
    Route::get('/boutique/{product}', Shop\ProductShow::class)->whereUlid('product')->name('shop.show');
});
Route::get('/boutique/videos/{video}/fichier', [ProductVideoController::class, 'show'])->name('shop.video');

// Calendrier public (EVT-02) et liste des engagés (EVT-08).
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/direct', Competition\LiveNow::class)->name('live');
    Route::get('/classement', Competition\Rankings::class)->name('rankings');
    Route::get('/videos', Media\Videos::class)->name('videos');
    Route::get('/videos/{video}', Media\VideoShow::class)->name('videos.show');
    Route::get('/recherche', Search::class)->name('search');
    Route::get('/calendrier', Events\Calendar::class)->name('calendar');
    Route::get('/calendrier/{event}', Events\PublicEvent::class)->name('calendar.show');
    Route::get('/calendrier/{event}/tirages', Competition\PublicDraws::class)->name('calendar.draws');
    Route::get('/calendrier/{event}/tirages/impression', [DrawPrintController::class, 'public'])->name('calendar.draws.print');
    Route::get('/calendrier/{event}/passage', Competition\RunningOrder::class)->name('calendar.order');
    Route::get('/calendrier/{event}/direct', Media\Live::class)->name('calendar.live');
    Route::get('/calendrier/{event}/resultats', Competition\Results::class)->name('calendar.results');
    Route::get('/calendrier/{event}/resultats/impression', [ResultsPrintController::class, 'public'])->name('calendar.results.print');
    Route::get('/ecrans/{event}/appel', Competition\CallScreen::class)->name('screens.call');
    Route::get('/ecrans/{event}/tirage', Competition\DrawScreen::class)->name('screens.draw');
});

// Tableau d'affichage (CMP-15) : plusieurs télévisions partagent l'adresse de la salle.
Route::middleware('throttle:1200,1')->group(function () {
    Route::get('/tableau/{event}/{tatami}', Competition\Scoreboard::class)->whereNumber('tatami')->name('scoreboard');
    Route::get('/tableau/combats/{contest}', [DeskController::class, 'watch'])->name('scoreboard.state');
});

// Lien signé, donné au club et à la fédération, qui s'ouvre aussi depuis l'application mobile.
Route::get('/recus/{payment}', function (Payment $payment) {
    abort_unless($payment->status === PaymentStatus::Confirmed, 404);

    return view('licences.receipt', ['payment' => $payment]);
})->middleware('signed')->name('receipts.show');

// ADM-08 : la carte s'ouvre par un lien temporaire, la vérification par le QR code.
Route::get('/licences/{licence}/carte', [LicenceCardController::class, 'show'])->middleware('signed')->name('licences.card');
Route::get('/licences/verifier/{licence}', [LicenceCardController::class, 'verify'])->middleware('throttle:60,1')->name('licences.verify');

// ACA-09 : ouverte en scannant le QR code d'un diplôme.
Route::get('/diplomes/verifier/{diploma}', [DiplomaController::class, 'verify'])->middleware('throttle:60,1')->name('diplomas.verify');

// EVT-11 : ouverte en scannant le QR code d'un badge.
Route::get('/accreditations/verifier/{badge}', [AccreditationController::class, 'verify'])->middleware('throttle:300,1')->name('accreditations.verify');

Route::middleware('guest')->group(function () {
    Route::get('/connexion', Identity\Login::class)->name('login');
    Route::get('/connexion/code', Identity\LoginCode::class)->name('login.code');
    Route::get('/inscription', Identity\Register::class)->name('register');
    Route::get('/mot-de-passe-oublie', Identity\ForgotPassword::class)->name('password.request');
    Route::get('/mot-de-passe/{challenge}', Identity\ResetPassword::class)->name('password.reset');
    Route::get('/invitation/{user}/{token}', Identity\AcceptInvitation::class)->name('invitation');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/tableau-de-bord', Federation\Dashboard::class)->name('dashboard');
    Route::view('/menu', 'menu')->name('menu');
    Route::get('/notifications', Identity\Notifications::class)->name('notifications');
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

    Route::middleware('can:manage-clubs')->group(function () {
        Route::get('/clubs', Federation\Clubs::class)->name('clubs');
        Route::get('/clubs/nouveau', Federation\ClubForm::class)->name('clubs.create');
        Route::get('/clubs/{club}/modifier', Federation\ClubForm::class)->name('clubs.edit');
    });
    Route::get('/ma-fiche', Athletes\MyProfile::class)->middleware('can:own-athlete')->name('my-athlete');

    Route::middleware('can:manage-athletes')->group(function () {
        Route::get('/athletes', Athletes\Athletes::class)->name('athletes');
        Route::get('/athletes/nouveau', Athletes\AthleteForm::class)->name('athletes.create');
        Route::get('/athletes/transferts', Athletes\Transfers::class)->name('athletes.transfers');
        Route::get('/athletes/{athlete}/transferer', Athletes\TransferForm::class)->name('athletes.transfer');
        Route::get('/athletes/{athlete}/modifier', Athletes\AthleteForm::class)->name('athletes.edit');
    });
    Route::get('/licences/verifier', Licences\VerifyLicence::class)->middleware('can:verify-licences')->name('licences.check');
    Route::middleware('can:manage-licences')->group(function () {
        Route::get('/licences', Licences\Licences::class)->name('licences');
        Route::get('/licences/nouvelle', Licences\LicenceForm::class)->name('licences.create');
        Route::get('/paiements', Licences\Payments::class)->name('payments');
    });
    Route::middleware('can:manage-events')->group(function () {
        Route::get('/evenements/nouveau', Events\EventForm::class)->name('events.create');
        Route::get('/evenements/{event}/designations', Events\EventStaff::class)->name('events.staff');
        Route::get('/evenements/{event}/accreditations', Events\Accreditations::class)->name('events.badges');
        Route::post('/evenements/{event}/accreditations/impression', [AccreditationController::class, 'print'])->name('events.badges.print');
        Route::get('/evenements/{event}/modifier', Events\EventForm::class)->name('events.edit');
    });
    Route::get('/evenements/{event}/tirages', Competition\Draws::class)->middleware('can:manage-draws')->name('events.draws');
    Route::get('/evenements/{event}/tirages/impression', [DrawPrintController::class, 'federation'])->middleware('can:manage-draws')->name('events.draws.print');
    Route::get('/evenements/{event}/resultats/impression', [ResultsPrintController::class, 'federation'])->middleware('can:manage-draws')->name('events.results.print');
    Route::middleware('can:manage-entries')->group(function () {
        Route::get('/evenements', Events\Events::class)->name('events');
        Route::get('/evenements/{event}', Events\EventShow::class)->name('events.show');
        Route::get('/evenements/{event}/dossards', Shop\BibOrder::class)->name('events.bibs');
        Route::get('/evenements/{event}/engager', Events\EntryForm::class)->name('events.enter');
    });

    // Le staff désigné ouvre la pesée et les combats ; chaque écran et son service vérifient l'événement.
    Route::get('/mes-designations', Events\Designations::class)->middleware('can:view-designations')->name('designations');
    Route::get('/evenements/{event}/pesee', Events\WeighIns::class)->name('events.weigh-ins');
    Route::get('/evenements/{event}/combats', Competition\Contests::class)->name('events.contests');
    Route::get('/evenements/{event}/videos/ajouter', Media\AddVideo::class)->name('events.videos.add');
    Route::middleware('throttle:1200,1')->controller(VideoUploadController::class)->group(function () {
        Route::post('/combats/{contest}/video', 'store')->name('videos.uploads.store');
        Route::post('/videos/envois/{upload}', 'append')->name('videos.uploads.append');
    });
    Route::get('/evenements/{event}/direct', Media\Streams::class)->name('events.streams');
    Route::get('/evenements/{event}/direct/{tatami}/camera', Media\Camera::class)->whereNumber('tatami')->name('events.camera');
    Route::get('/pupitre/{event}/{tatami}', Competition\Desk::class)->whereNumber('tatami')->name('desk');
    Route::controller(DeskController::class)->prefix('/pupitre/combats/{contest}')->group(function () {
        Route::get('/', 'show')->name('desk.state');
        Route::post('/actions', 'store')->name('desk.act');
        Route::post('/resultat', 'confirm')->name('desk.confirm');
        Route::post('/corrections', 'correct')->name('desk.correct');
        Route::post('/reouverture', 'reopen')->name('desk.reopen');
    });

    Route::middleware('can:write-contents')->group(function () {
        Route::get('/academie/gestion', Academy\ManageContents::class)->name('academy.manage');
        Route::get('/academie/gestion/nouveau', Academy\ContentForm::class)->name('academy.create');
        Route::get('/academie/gestion/{content}', Academy\ContentForm::class)->name('academy.edit');
        Route::middleware('throttle:1200,1')->controller(LearningContentController::class)->group(function () {
            Route::post('/academie/gestion/{content}/fichier', 'store')->name('academy.uploads.store');
            Route::post('/academie/envois/{upload}', 'append')->name('academy.uploads.append');
        });
    });

    // Boutique : le catalogue se modifie ici ; il se lit sans compte, plus haut.
    Route::middleware('can:manage-shop')->group(function () {
        Route::get('/boutique/nouveau', Shop\ProductForm::class)->name('shop.create');
        Route::get('/boutique/{product}/modifier', Shop\ProductForm::class)->name('shop.edit');
        Route::middleware('throttle:1200,1')->controller(ProductVideoController::class)->group(function () {
            Route::post('/boutique/{product}/videos', 'store')->name('shop.videos.store');
            Route::post('/boutique/videos/envois/{upload}', 'append')->name('shop.videos.append');
        });
    });
    Route::get('/commandes', Shop\Orders::class)->middleware('can:view-orders')->name('orders');
    Route::get('/commandes/{order}', Shop\OrderShow::class)->middleware('can:view-orders')->name('orders.show');

    Route::get('/classement/impression', RankingPrintController::class)->name('rankings.print');

    // Diplômes de DAN (ACA-09).
    Route::get('/diplomes/{diploma}', [DiplomaController::class, 'show'])->name('diplomas.show');
    Route::get('/diplomes/passage/{exam}', [DiplomaController::class, 'all'])->middleware('can:manage-exams')->name('diplomas.all');

    // Passages de DAN (ACA-04 à ACA-07) : le staff règle, le club ou l'athlète dépose son dossier.
    Route::middleware('can:view-exams')->prefix('/passages-de-dan')->group(function () {
        Route::get('/', Academy\Exams::class)->name('dan');
        Route::get('/dossiers/{candidate}', Academy\CandidateShow::class)->name('dan.candidate');
        Route::middleware('throttle:1200,1')->controller(CandidateDocumentController::class)->group(function () {
            Route::get('/pieces/{document}', 'show')->name('dan.document');
            Route::post('/dossiers/{candidate}/pieces/{item}', 'store')->name('dan.uploads.store');
            Route::post('/envois/{upload}', 'append')->name('dan.uploads.append');
        });
        Route::get('/{event}', Academy\ExamShow::class)->name('dan.show');
        Route::get('/{event}/inscrire', Academy\CandidateForm::class)->name('dan.apply');
        Route::get('/{event}/resultats', Academy\ExamResults::class)->middleware('can:manage-exams')->name('dan.results');
        // Vidéos du passage (ACA-08).
        Route::middleware('can:manage-exams')->group(function () {
            Route::get('/{event}/videos', Academy\ExamVideos::class)->name('dan.videos');
            Route::middleware('throttle:1200,1')->controller(ExamVideoController::class)->group(function () {
                Route::post('/{event}/videos/{target}', 'store')->name('dan.videos.store');
                Route::post('/videos/envois/{upload}', 'append')->name('dan.videos.append');
            });
        });
    });

    Route::get('/annonces', Federation\Announcements::class)->middleware('can:send-announcements')->name('announcements');
    Route::get('/journal', Federation\Journal::class)->middleware('can:view-audit')->name('audit');
    Route::get('/parametres/{section?}', Federation\Settings::class)->middleware('can:view-settings')->name('settings');

    Route::post('/deconnexion', function (Request $request) {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    })->name('logout');
});

// Une adresse inconnue passe aussi par ici : la page d'erreur suit la langue choisie.
Route::fallback(fn () => abort(404))->where('fallbackPlaceholder', '(?!api(/|$)).*');
