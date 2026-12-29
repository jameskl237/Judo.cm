<?php

namespace App\Models;

use App\Enums\ContestPhase;
use App\Enums\ContestState;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Combat d'un tirage, ou place d'un exempt. */
class Contest extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'phase' => ContestPhase::class, 'state' => ContestState::class, 'number' => 'integer', 'round' => 'integer', 'position' => 'integer',
            'tatami' => 'integer', 'running_order' => 'integer', 'planned_at' => 'immutable_datetime', 'called_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Draw, $this> */
    public function draw(): BelongsTo
    {
        return $this->belongsTo(Draw::class);
    }

    /** @return BelongsTo<Entry, $this> */
    public function white(): BelongsTo
    {
        return $this->belongsTo(Entry::class, 'white_entry_id');
    }

    /** @return BelongsTo<Entry, $this> */
    public function blue(): BelongsTo
    {
        return $this->belongsTo(Entry::class, 'blue_entry_id');
    }

    /** @return HasMany<ContestReferee, $this> */
    public function referees(): HasMany
    {
        return $this->hasMany(ContestReferee::class)->orderBy('position');
    }

    /** Un des combattants sort de cet autre combat du même tirage, ou de sa poule. */
    public function comesFrom(Contest $other): bool
    {
        foreach (array_filter([$this->white_from, $this->blue_from]) as $from) {
            [$kind, $target] = explode(':', $from);
            if ($kind === 'pool' ? $other->pool === $target : (string) $other->number === $target) {
                return true;
            }
        }

        return false;
    }

    public function isBye(): bool
    {
        return $this->state === ContestState::Bye;
    }

    public function label(): string
    {
        return match ($this->phase) {
            ContestPhase::Pool => "Poule {$this->pool}, tour {$this->round}",
            ContestPhase::Bracket => self::roundName($this->round),
            ContestPhase::Repechage => "Repêchage {$this->position}",
            ContestPhase::Bronze => "Bronze {$this->position}",
        };
    }

    /** « Vainqueur combat 3 », tant que l'athlète n'est pas connu. */
    public static function sourceLabel(string $from): string
    {
        [$kind, $target, $rank] = [...explode(':', $from), null];

        return match ($kind) {
            'winner' => "Vainqueur combat {$target}",
            'loser' => "Perdant combat {$target}",
            default => ($rank === '1' ? '1er' : "{$rank}e")." de la poule {$target}",
        };
    }

    /** Le tour, d'après son nombre de places. */
    public static function roundName(int $round): string
    {
        return match ($round) {
            2 => 'Finale',
            4 => 'Demi-finales',
            8 => 'Quarts de finale',
            16 => 'Huitièmes de finale',
            default => intdiv($round, 2).'es de finale',
        };
    }
}
