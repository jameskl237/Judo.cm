<?php

namespace App\Models;

use App\Enums\ContestPhase;
use App\Enums\ContestState;
use App\Enums\WinReason;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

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
            'rules' => 'array', 'win_reason' => WinReason::class, 'finished_at' => 'immutable_datetime', 'result' => 'array',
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

    /** @return BelongsTo<Entry, $this> */
    public function winner(): BelongsTo
    {
        return $this->belongsTo(Entry::class, 'winner_entry_id');
    }

    /** Le vainqueur, ou l'exempt qui passe sans combattre. Null tant qu'il n'est pas connu. */
    public function victor(): ?Entry
    {
        $id = $this->isBye() ? $this->white_entry_id : $this->winner_entry_id;

        return $id === null ? null : ($id === $this->white_entry_id ? $this->white : $this->blue);
    }

    /** Journal du pupitre. @return HasMany<ContestAction, $this> */
    public function actions(): HasMany
    {
        return $this->hasMany(ContestAction::class);
    }

    /** @return HasMany<ContestReferee, $this> */
    public function referees(): HasMany
    {
        return $this->hasMany(ContestReferee::class)->orderBy('position');
    }

    /** Sa vidéo, même retirée. Les pages publiques lisent publicVideo. @return HasOne<ContestVideo, $this> */
    public function video(): HasOne
    {
        return $this->hasOne(ContestVideo::class);
    }

    /** @return HasOne<ContestVideo, $this> */
    public function publicVideo(): HasOne
    {
        return $this->video()->whereNull('withdrawn_at');
    }

    /** Un des combattants sort de cet autre combat du même tirage, ou de sa poule. */
    public function comesFrom(Contest $other): bool
    {
        return $this->sidesFrom($other) !== [];
    }

    /** Les places que cet autre combat désigne. @return list<string> white, blue */
    public function sidesFrom(Contest $other): array
    {
        return array_values(array_filter(['white', 'blue'], function (string $side) use ($other): bool {
            [$kind, $target] = [...explode(':', (string) $this->{"{$side}_from"}), null];

            return $target !== null && ($kind === 'pool' ? $other->pool === $target : (string) $other->number === $target);
        }));
    }

    /** Le résultat validé, pour l'API. @return array<string, mixed> */
    public function outcome(): array
    {
        return [
            'winner' => match (true) {
                $this->winner_entry_id === null => null,
                $this->winner_entry_id === $this->white_entry_id => 'white',
                default => 'blue',
            },
            'win_reason' => $this->win_reason?->value, 'result' => $this->result, 'finished_at' => $this->finished_at?->toIso8601String(),
        ];
    }

    /** Encore à appeler. Un combat gagné sans adversaire est déjà terminé. */
    public function isWaiting(): bool
    {
        return $this->called_at === null && $this->state === ContestState::Pending;
    }

    public function isBye(): bool
    {
        return $this->state === ContestState::Bye;
    }

    public function label(): string
    {
        return match ($this->phase) {
            ContestPhase::Pool => __('Poule :pool, tour :round', ['pool' => $this->pool, 'round' => $this->round]),
            ContestPhase::Bracket => self::roundName($this->round),
            ContestPhase::Repechage => __('Repêchage :position', ['position' => $this->position]),
            ContestPhase::Bronze => __('Bronze :position', ['position' => $this->position]),
        };
    }

    /** « Demi-finale » : le tour d'un seul combat, pour les écrans de salle. */
    public function stage(): string
    {
        return match ([$this->phase, $this->round]) {
            [ContestPhase::Bracket, 4] => __('Demi-finale'),
            [ContestPhase::Bracket, 8] => __('Quart de finale'),
            [ContestPhase::Bracket, 16] => __('Huitième de finale'),
            default => $this->label(),
        };
    }

    /** « Vainqueur combat 3 », tant que l'athlète n'est pas connu. */
    public static function sourceLabel(string $from): string
    {
        [$kind, $target, $rank] = [...explode(':', $from), null];

        return match ($kind) {
            'winner' => __('Vainqueur combat :target', ['target' => $target]),
            'loser' => __('Perdant combat :target', ['target' => $target]),
            default => __(':rank de la poule :pool', ['rank' => $rank === '1' ? __('1er') : __(':ranke', ['rank' => $rank]), 'pool' => $target]),
        };
    }

    /** Le tour, d'après son nombre de places. */
    public static function roundName(int $round): string
    {
        return match ($round) {
            2 => __('Finale'),
            4 => __('Demi-finales'),
            8 => __('Quarts de finale'),
            16 => __('Huitièmes de finale'),
            default => __('1/:round de finale', ['round' => intdiv($round, 2)]),
        };
    }
}
