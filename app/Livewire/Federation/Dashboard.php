<?php

namespace App\Livewire\Federation;

use App\Models\Licence;
use App\Services\Federation\DashboardService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Trois accueils : la fédération, un club, ou un compte personnel. */
#[Title('Tableau de bord')]
class Dashboard extends Component
{
    public function render(DashboardService $dashboard): View
    {
        $user = Auth::user();

        if (! $user->can('manage-licences')) {
            return view('dashboard.personal', [
                'user' => $user,
                'licences' => Licence::with(['season', 'club', 'user', 'athlete'])->where(fn ($query) => $query->where('user_id', $user->id)
                    ->orWhereRelation('athlete', 'user_id', $user->id))->latest()->get(),
                'notifications' => $user->notifications()->limit(3)->get(),
            ]);
        }

        $stats = $dashboard->for($user);

        return $user->can('manage-clubs')
            ? view('dashboard.federation', [
                ...$stats,
                'byRegion' => $dashboard->licensedByRegion($stats['season']),
                'byCategory' => $dashboard->licensedByCategory($stats['season']),
            ])
            : view('dashboard.club', [
                ...$stats,
                'clubs' => $user->roleAssignments()->with('club.region')->whereNotNull('scope_id')->get()->pluck('club')->filter()->unique('id'),
            ]);
    }
}
