<?php

namespace App\Livewire\Licences;

use App\Enums\PaymentOperator;
use App\Enums\PaymentStatus;
use App\Models\EntryFee;
use App\Models\Licence;
use App\Models\Payment;
use App\Models\WeighIn;
use App\Services\Federation\CsvExport;
use App\Services\Payments\PaymentReport;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Title('Paiements')]
class Payments extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'statut')]
    public string $status = '';

    #[Url(as: 'operateur')]
    public string $operator = '';

    #[Url(as: 'mois')]
    public string $month = '';

    #[Url(as: 'paiement')]
    public ?string $selectedId = null;

    public function updated(string $property): void
    {
        if ($property !== 'selectedId') {
            $this->resetPage();
        }
    }

    public function select(string $id): void
    {
        $this->selectedId = $id;
    }

    public function filter(string $status): void
    {
        $this->status = $status;
        $this->resetPage();
    }

    public function export(PaymentReport $report): StreamedResponse
    {
        $rows = $this->filtered($report)->lazy()->map(fn (Payment $payment): array => [
            $payment->created_at->tz('Africa/Douala')->format(__('d/m/Y H:i')), $payment->receipt_number, $payment->provider_reference, $payment->payer_name,
            $payment->payable?->paymentLabel(), $payment->operator->label(), $payment->amount, $payment->status->label(),
        ]);

        return CsvExport::download('paiements', [__('Date'), __('Reçu'), __('Transaction'), __('Payeur'), __('Objet'), __('Opérateur'), __('Montant FCFA'), __('Statut')], $rows);
    }

    public function render(PaymentReport $report): View
    {
        $payments = $this->filtered($report)->paginate(20);
        $first = $report->visibleTo(Auth::user())->min('payments.created_at');
        $months = [];
        for ($month = now()->startOfMonth(); $first && $month->endOfMonth()->gte($first) && count($months) < 24; $month = $month->startOfMonth()->subMonth()) {
            $months[$month->format('Y-m')] = ucfirst($month->isoFormat(__('MMMM YYYY')));
        }

        return view('licences.payments', [
            'payments' => $payments,
            'months' => $months,
            'totals' => $report->totals($report->search(Auth::user(), $this->month)),
            'statuses' => PaymentStatus::cases(),
            'operators' => PaymentOperator::cases(),
            'selected' => $this->selectedId ? $this->withDetails($report->visibleTo(Auth::user()))->find($this->selectedId) : null,
        ]);
    }

    /** @return Builder<Payment> */
    private function filtered(PaymentReport $report): Builder
    {
        $this->authorize('manage-licences');

        return $this->withDetails($report->search(Auth::user(), $this->month, $this->search))
            ->when(PaymentStatus::tryFrom($this->status), fn ($query, $status) => $query->where('status', $status))
            ->when(PaymentOperator::tryFrom($this->operator), fn ($query, $operator) => $query->where('operator', $operator))
            ->latest()->latest('id');
    }

    /** @param Builder<Payment> $query @return Builder<Payment> */
    private function withDetails(Builder $query): Builder
    {
        return $query->with(['payer', 'payerClub', 'payable' => fn (MorphTo $morph) => $morph->morphWith([
            Licence::class => ['club', 'season', 'athlete', 'user'], WeighIn::class => ['category', 'entry.athlete', 'entry.event'],
            EntryFee::class => ['event', 'entries.athlete', 'entries.user'],
        ])]);
    }
}
