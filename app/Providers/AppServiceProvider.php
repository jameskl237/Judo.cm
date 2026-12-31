<?php

namespace App\Providers;

use App\Contracts\PaymentGateway;
use App\Contracts\VideoProvider;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\Athlete;
use App\Models\EntryFee;
use App\Models\Event;
use App\Models\Licence;
use App\Models\Order;
use App\Models\User;
use App\Models\WeighIn;
use App\Services\Identity\AccessService;
use App\Services\Media\MediaServer;
use App\Services\Payments\SimulatedGateway;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\DevCommands;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Le paiement simulé ne quitte jamais le poste de développement.
        $this->app->bind(PaymentGateway::class, function (): PaymentGateway {
            abort_unless(
                config('services.payments.gateway') === 'simulated' && $this->app->environment('local', 'testing'),
                503, "Le paiement en ligne n'est pas encore disponible.",
            );

            return new SimulatedGateway;
        });

        $this->app->bind(VideoProvider::class, function (): VideoProvider {
            abort_unless(config('services.video.provider') === 'mediamtx', 503, "Le direct vidéo n'est pas disponible.");

            return new MediaServer;
        });
    }

    public function boot(): void
    {
        // Nom stable en base, indépendant du nom de la classe.
        Relation::morphMap(['licence' => Licence::class, 'weigh_in' => WeighIn::class, 'entry_fee' => EntryFee::class, 'order' => Order::class]);

        Gate::define('manage-accounts', fn (User $user): bool => app(AccessService::class)->canManageAccounts($user));
        Gate::define('manage-clubs', fn (User $user): bool => app(AccessService::class)->canManageClubs($user));
        Gate::define('manage-athletes', fn (User $user): bool => app(AccessService::class)->athleteClubIds($user) !== []);
        Gate::define('own-athlete', fn (User $user): bool => app(AccessService::class)->canManageOwnPhoto($user, $user->id)
            && Athlete::where('user_id', $user->id)->exists());
        Gate::define('manage-events', fn (User $user): bool => app(AccessService::class)->canManageEvents($user));
        Gate::define('designate', fn (User $user): bool => app(AccessService::class)->canDesignate($user));
        Gate::define('decide-category-changes', fn (User $user): bool => app(AccessService::class)->canDecideCategoryChanges($user));
        Gate::define('manage-draws', fn (User $user): bool => app(AccessService::class)->canManageDraws($user));
        Gate::define('broadcast', fn (User $user, Event $event): bool => app(AccessService::class)->canBroadcast($user, $event->id));
        Gate::define('withdraw-videos', fn (User $user): bool => app(AccessService::class)->canWithdrawVideos($user));
        Gate::define('write-contents', fn (User $user): bool => app(AccessService::class)->canWriteContents($user));
        Gate::define('review-contents', fn (User $user): bool => app(AccessService::class)->canReviewContents($user));
        Gate::define('manage-exams', fn (User $user): bool => app(AccessService::class)->canManageExams($user));
        Gate::define('view-exams', fn (User $user): bool => $user->can('manage-exams') || $user->can('manage-entries') || $user->can('own-athlete'));
        Gate::define('manage-shop', fn (User $user): bool => app(AccessService::class)->canManageShop($user));
        Gate::define('view-orders', fn (User $user): bool => app(AccessService::class)->canOrder($user) || app(AccessService::class)->canViewOrders($user));
        Gate::define('view-designations', fn (User $user): bool => app(AccessService::class)->hasDesignations($user));
        Gate::define('manage-entries', fn (User $user): bool => app(AccessService::class)->eventClubIds($user) !== []);
        Gate::define('manage-licences', fn (User $user): bool => app(AccessService::class)->licenceClubIds($user) !== []);
        Gate::define('verify-licences', fn (User $user): bool => app(AccessService::class)->canVerifyLicences($user));
        Gate::define('send-announcements', fn (User $user): bool => app(AccessService::class)->canSendAnnouncements($user));
        Gate::define('view-audit', fn (User $user): bool => app(AccessService::class)->canViewAudit($user));
        Gate::define('view-settings', fn (User $user): bool => app(AccessService::class)->canManageClubs($user));
        Gate::define('manage-settings', fn (User $user): bool => app(AccessService::class)->canConfigure($user));

        // « composer run dev » lance aussi le planificateur, comme en production.
        DevCommands::artisan('schedule:work', 'scheduler');

        // Un compte désactivé est aussi bloqué pendant les actions Livewire.
        Livewire::addPersistentMiddleware([EnsureAccountIsActive::class]);
    }
}
