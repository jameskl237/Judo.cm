<?php

namespace App\Services\Federation;

use App\Enums\LicenceStatus;
use App\Enums\PaymentStatus;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\Licence;
use App\Models\Region;
use App\Models\Season;
use App\Models\User;
use App\Services\Athletes\AthleteService;
use App\Services\Payments\PaymentReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Chiffres de la saison en cours (ADM-10). */
class DashboardService
{
    public function __construct(
        private SettingsService $settings,
        private AthleteService $athletes,
        private LicenceService $licences,
        private PaymentReport $payments,
    ) {}

    /** @return array<string, mixed> chiffres limités aux clubs de ce compte */
    public function for(User $actor): array
    {
        $season = $this->settings->currentSeason();
        $licences = fn (): Builder => $this->licences->managedBy($actor)->where('season_id', $season?->id);
        $byStatus = $licences()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        // Les paiements du club, même si l'athlète et sa licence sont partis ailleurs.
        $revenue = $this->payments->visibleTo($actor)->where('status', PaymentStatus::Confirmed)
            ->whereHasMorph('payable', [Licence::class], fn ($query) => $query->where('season_id', $season?->id));

        return [
            'season' => $season,
            'activeClubs' => Club::where('active', true)->count(),
            'newClubs' => $season ? Club::where('active', true)->where('created_at', '>=', $season->starts_on)->count() : 0,
            'athletes' => $this->athletes->managedBy($actor)->count(),
            'byStatus' => collect(LicenceStatus::cases())->reject(fn ($status) => $status === LicenceStatus::Expired)
                ->mapWithKeys(fn (LicenceStatus $status) => [$status->value => (int) ($byStatus[$status->value] ?? 0)]),
            'revenue' => (int) $revenue->sum('amount'),
            // Le plus ancien d'abord : c'est le dossier qui attend depuis le plus longtemps.
            'queue' => $licences()->with(['club.region', 'athlete', 'user', 'payment', 'season'])
                ->whereIn('status', [LicenceStatus::Paid, LicenceStatus::Requested])
                ->orderByRaw('case when status = ? then 0 else 1 end', [LicenceStatus::Paid->value])
                ->oldest()->orderBy('id')->limit(5)->get(),
        ];
    }

    /** Licences validées par région, toutes les régions actives comprises. @return Collection<string, int> */
    public function licensedByRegion(?Season $season): Collection
    {
        $counts = Licence::where(['season_id' => $season?->id, 'licences.status' => LicenceStatus::Validated])
            ->join('clubs', 'clubs.id', '=', 'licences.club_id')->toBase()
            ->selectRaw('clubs.region_id, count(*) as total')->groupBy('clubs.region_id')->pluck('total', 'region_id');

        return Region::orderBy('position')->get()->filter(fn (Region $region) => $region->active || $counts->has($region->id))
            ->mapWithKeys(fn (Region $region) => [$region->name => (int) ($counts[$region->id] ?? 0)])->sortDesc();
    }

    /** Athlètes licenciés par catégorie d'âge. @return Collection<string, int> */
    public function licensedByCategory(?Season $season): Collection
    {
        return Licence::where(['season_id' => $season?->id, 'licences.status' => LicenceStatus::Validated])
            ->join('athletes', 'athletes.id', '=', 'licences.athlete_id')->toBase()
            ->selectRaw('athletes.birth_date, count(*) as total')->groupBy('athletes.birth_date')->get()
            ->groupBy(fn (object $row) => $this->athletes->ageCategory(new Athlete(['birth_date' => $row->birth_date]))->name ?? __('Hors catégorie'))
            ->map(fn (Collection $rows) => (int) $rows->sum('total'))->sortDesc();
    }
}
