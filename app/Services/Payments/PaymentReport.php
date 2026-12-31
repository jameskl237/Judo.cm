<?php

namespace App\Services\Payments;

use App\Enums\PaymentOperator;
use App\Enums\PaymentStatus;
use App\Models\EntryFee;
use App\Models\Licence;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Models\WeighIn;
use App\Services\Identity\AccessService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Suivi en lecture seule : seul le retour signé de l'opérateur confirme un paiement. */
class PaymentReport
{
    public function __construct(private AccessService $access) {}

    /** Tous pour la fédération, ceux de son club pour un responsable. @return Builder<Payment> */
    public function visibleTo(User $actor): Builder
    {
        $clubIds = $this->access->licenceClubIds($actor);

        return Payment::query()->when($clubIds !== null, fn ($query) => $query
            ->whereIn('payer_club_id', $clubIds));
    }

    /**
     * @param  string  $month  AAAA-MM, ou vide pour tous les mois
     * @return Builder<Payment>
     */
    public function search(User $actor, string $month = '', string $term = ''): Builder
    {
        $query = $this->visibleTo($actor);

        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $start = CarbonImmutable::parse("$month-01");
            $query->where('payments.created_at', '>=', $start)->where('payments.created_at', '<', $start->addMonth());
        }
        if (($term = Str::squish($term)) !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(fn ($query) => $query->whereAny(['receipt_number', 'provider_reference'], 'like', $like)
                ->orWhereRelation('payerClub', 'name', 'like', $like)
                ->orWhereHasMorph('payable', [Licence::class], fn ($query) => $query->search($term))
                ->orWhereHasMorph('payable', [EntryFee::class], fn ($query) => $query->whereHas('entries', fn ($query) => $query
                    ->whereHas('athlete', fn ($query) => $query->search($term))->orWhereHas('user', function ($query) use ($term) {
                        foreach (explode(' ', $term) as $word) {
                            $query->whereAny(['last_name', 'first_name'], 'like', '%'.addcslashes($word, '%_\\').'%');
                        }
                    })))
                ->orWhereHasMorph('payable', [Order::class], fn ($query) => $query->where('number', 'like', $like)->orWhereHas('buyer', function ($query) use ($term) {
                    foreach (explode(' ', $term) as $word) {
                        $query->whereAny(['last_name', 'first_name'], 'like', '%'.addcslashes($word, '%_\\').'%');
                    }
                }))
                ->orWhereHasMorph('payable', [WeighIn::class], fn ($query) => $query->whereHas('entry.athlete', fn ($query) => $query->search($term))));
        }

        return $query;
    }

    /**
     * @param  Builder<Payment>  $query
     * @return array{received: int, count: int, pending: int, operators: array<string, int>}
     */
    public function totals(Builder $query): array
    {
        $rows = $query->clone()->toBase()->selectRaw('status, operator, count(*) as total, sum(amount) as amount')->groupBy('status', 'operator')->get();
        $confirmed = $rows->where('status', PaymentStatus::Confirmed->value);

        return [
            'received' => (int) $confirmed->sum('amount'),
            'count' => (int) $confirmed->sum('total'),
            'pending' => (int) $rows->where('status', PaymentStatus::Pending->value)->sum('total'),
            'operators' => collect(PaymentOperator::cases())
                ->mapWithKeys(fn ($operator) => [$operator->value => (int) $confirmed->where('operator', $operator->value)->sum('amount')])->all(),
        ];
    }
}
