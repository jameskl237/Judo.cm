<?php

namespace App\Livewire\Licences;

use App\Contracts\PaymentGateway;
use App\Enums\LicenceFunction;
use App\Enums\LicenceStatus;
use App\Models\Licence;
use App\Models\Season;
use App\Services\Federation\LicenceService;
use App\Services\Identity\AccessService;
use App\Services\Payments\PaymentService;
use App\Services\Payments\SimulatedGateway;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Licences')]
class Licences extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'statut')]
    public string $status = '';

    #[Url(as: 'type')]
    public string $function = '';

    #[Url(as: 'saison')]
    public string $season = '';

    #[Url(as: 'licence')]
    public ?string $selectedId = null;

    public string $operator = 'mtn';

    public string $phone = '';

    public string $reason = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'function', 'season'], true)) {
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
        session()->flash('status', "Licence {$licence->number} validée.");
    }

    public function refuse(LicenceService $licences): void
    {
        $this->resetErrorBag();
        $licences->refuse(Auth::user(), $this->selected($licences), $this->reason);
        $this->reset('reason');
        session()->flash('status', 'Licence refusée.');
    }

    public function resubmit(LicenceService $licences): void
    {
        $this->resetErrorBag();
        $licences->resubmit(Auth::user(), $this->selected($licences));
        session()->flash('status', 'Demande représentée à la fédération.');
    }

    public function render(LicenceService $licences, AccessService $access): View
    {
        $this->authorize('manage-licences');
        $actor = Auth::user();
        $relations = ['season', 'club.region', 'athlete.grade', 'athlete.weightCategory', 'user', 'payment'];
        $status = LicenceStatus::tryFrom($this->status);
        $filtered = fn () => $licences->managedBy($actor)
            ->when($this->season !== '', fn ($query) => $query->where('season_id', $this->season));

        return view('licences.licences', [
            'licences' => $filtered()->with($relations)
                ->search($this->search)
                ->when($status, fn ($query) => $query->withStatus($status))
                ->when($this->function !== '', fn ($query) => $query->where('function', $this->function))
                ->latest()->latest('id')->paginate(20),
            'counts' => collect(LicenceStatus::cases())->mapWithKeys(fn (LicenceStatus $s) => [$s->value => $filtered()->withStatus($s)->count()]),
            'total' => $filtered()->count(),
            'functions' => LicenceFunction::cases(),
            'seasons' => Season::orderByDesc('starts_on')->get(),
            'selected' => $this->selectedId ? $licences->managedBy($actor)->with($relations)->find($this->selectedId) : null,
            'canDecide' => $access->canDecideLicences($actor),
            'simulated' => config('services.payments.gateway') === 'simulated',
        ]);
    }

    private function selected(LicenceService $licences): Licence
    {
        return $licences->managedBy(Auth::user())->with(['season', 'payment'])->findOrFail($this->selectedId);
    }
}
