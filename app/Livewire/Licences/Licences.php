<?php

namespace App\Livewire\Licences;

use App\Contracts\PaymentGateway;
use App\Enums\LicenceFunction;
use App\Enums\LicenceStatus;
use App\Enums\ReferenceList;
use App\Livewire\SuggestsSearch;
use App\Models\Licence;
use App\Models\Season;
use App\Services\Federation\CsvExport;
use App\Services\Federation\LicenceService;
use App\Services\Federation\SettingsService;
use App\Services\Identity\AccessService;
use App\Services\Payments\PaymentService;
use App\Services\Payments\SimulatedGateway;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Title('Licences')]
class Licences extends Component
{
    use SuggestsSearch;
    use WithPagination;

    private const RELATIONS = ['season', 'club.region', 'athlete.grade', 'athlete.weightCategory', 'user', 'payment'];

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'statut')]
    public string $status = '';

    #[Url(as: 'type')]
    public string $function = '';

    #[Url(as: 'saison')]
    public string $season = '';

    #[Url]
    public string $region = '';

    #[Url(as: 'licence')]
    public ?string $selectedId = null;

    public string $operator = 'mtn';

    public string $phone = '';

    public string $reason = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'function', 'season', 'region'], true)) {
            $this->resetPage();
        }
    }

    public function filter(string $status): void
    {
        $this->status = $status;
        $this->resetPage();
    }

    public function select(string $id): void
    {
        $this->selectedId = $id;
        $this->reset('phone', 'reason');
        $this->resetErrorBag();
    }

    public function pay(LicenceService $licences): void
    {
        $this->resetErrorBag();
        $licences->pay(Auth::user(), $this->selected($licences), $this->only(['operator', 'phone']));
        $this->reset('phone');
    }

    /** Poste de développement seulement : joue le retour signé de l'agrégateur. */
    public function simulate(bool $succeeded, LicenceService $licences, PaymentService $payments, PaymentGateway $gateway): void
    {
        abort_unless($gateway instanceof SimulatedGateway, 404);
        $payment = $this->selected($licences)->payment ?? abort(404);
        $payments->handleCallback($gateway->callback($payment, $succeeded));
    }

    public function approve(LicenceService $licences): void
    {
        $this->resetErrorBag();
        $licence = $licences->approve(Auth::user(), $this->selected($licences));
        session()->flash('status', __('Licence :number validée.', ['number' => $licence->number]));
    }

    public function refuse(LicenceService $licences): void
    {
        $this->resetErrorBag();
        $licences->refuse(Auth::user(), $this->selected($licences), $this->reason);
        $this->reset('reason');
        session()->flash('status', __('Licence refusée.'));
    }

    public function resubmit(LicenceService $licences): void
    {
        $this->resetErrorBag();
        $licences->resubmit(Auth::user(), $this->selected($licences));
        session()->flash('status', __('Demande représentée à la fédération.'));
    }

    public function export(LicenceService $licences): StreamedResponse
    {
        $rows = $this->filtered($licences)->with(self::RELATIONS)->lazy()->map(fn (Licence $licence): array => [
            $licence->number, $licence->holder_name, $licence->function->label(), $licence->club->name, $licence->club->region->name,
            $licence->season->name, $licence->amount, $licence->payment?->status->label(), $licence->currentStatus()->label(), $licence->created_at->format(__('d/m/Y')),
        ]);

        return CsvExport::download('licences', ['N°', __('Titulaire'), __('Type'), __('Club'), __('Région'), __('Saison'), __('Montant FCFA'), __('Paiement'), __('Statut'), __('Demande')], $rows);
    }

    public function render(LicenceService $licences, AccessService $access, SettingsService $settings): View
    {
        $this->authorize('manage-licences');
        $actor = Auth::user();
        $filtered = fn () => $this->scoped($licences);

        return view('licences.licences', [
            'suggestions' => $this->suggestions(),
            'licences' => $this->filtered($licences)->with(self::RELATIONS)->paginate(20),
            'counts' => collect(LicenceStatus::cases())->mapWithKeys(fn (LicenceStatus $s) => [$s->value => $filtered()->withStatus($s)->count()]),
            'total' => $filtered()->count(),
            'functions' => LicenceFunction::cases(),
            'seasons' => Season::orderByDesc('starts_on')->get(),
            'selected' => $this->selectedId ? $licences->managedBy($actor)->with(self::RELATIONS)->find($this->selectedId) : null,
            'regions' => $access->licenceClubIds($actor) === null ? $settings->entries(ReferenceList::Regions) : null,
            'canDecide' => $access->canDecideLicences($actor),
            'simulated' => config('services.payments.gateway') === 'simulated',
        ]);
    }

    /** Saison et région : ces deux filtres changent aussi les compteurs. @return Builder<Licence> */
    private function scoped(LicenceService $licences): Builder
    {
        return $licences->managedBy(Auth::user())
            ->when($this->season !== '', fn ($query) => $query->where('season_id', $this->season))
            ->when($this->region !== '', fn ($query) => $query->whereRelation('club', 'region_id', $this->region));
    }

    /** @return Builder<Licence> */
    private function filtered(LicenceService $licences): Builder
    {
        $this->authorize('manage-licences');
        $status = LicenceStatus::tryFrom($this->status);

        return $this->scoped($licences)
            ->search($this->search)
            ->when($status, fn ($query) => $query->withStatus($status))
            ->when($this->function !== '', fn ($query) => $query->where('function', $this->function))
            ->latest()->latest('id');
    }

    private function selected(LicenceService $licences): Licence
    {
        return $licences->managedBy(Auth::user())->with(['season', 'payment'])->findOrFail($this->selectedId);
    }

    protected function suggest(string $term): iterable
    {
        return $this->filtered(app(LicenceService::class))->with(['athlete', 'user', 'club'])->limit(8)->get()
            ->map(fn (Licence $licence): array => self::matches($licence->number, $term)
                ? ['label' => $licence->number, 'hint' => $licence->holder_name]
                : ['label' => $licence->holder_name, 'hint' => collect([$licence->number, $licence->club->name])->filter()->implode(' · ')]);
    }
}
