<?php

namespace App\Providers;

use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\User;
use App\Services\Identity\AccessService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::define('manage-accounts', fn (User $user): bool => app(AccessService::class)->canManageAccounts($user));

        // Un compte désactivé est aussi bloqué pendant les actions Livewire.
        Livewire::addPersistentMiddleware([EnsureAccountIsActive::class]);
    }
}
