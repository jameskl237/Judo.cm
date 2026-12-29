<?php

namespace App\Services\Federation;

use App\Enums\FeeType;
use App\Enums\ReferenceList;
use App\Models\Season;
use App\Models\User;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Saisons, tarifs et listes de référence (ADM-09). */
class SettingsService
{
    public function __construct(private AccessService $access, private AuditLogger $audit) {}

    public function currentSeason(): ?Season
    {
        return Season::whereDate('starts_on', '<=', today())->whereDate('ends_on', '>=', today())->first();
    }

    /** Crée la saison qui suit la dernière, avec les mêmes tarifs. */
    public function prepareNextSeason(User $actor): Season
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($actor) {
            $latest = Season::with('fees')->orderByDesc('ends_on')->lockForUpdate()->first();

            if (! $latest || $latest->starts_on->isFuture()) {
                throw ValidationException::withMessages(['season' => __('La prochaine saison est déjà préparée.')]);
            }

            $startsOn = $latest->ends_on->addDay();
            $endsOn = $startsOn->addYearNoOverflow()->subDay();
            $season = Season::create([
                'name' => $this->seasonName($startsOn->year, $endsOn->year), 'starts_on' => $startsOn, 'ends_on' => $endsOn,
            ]);

            foreach ($latest->fees as $fee) {
                $season->fees()->create($fee->only(['type', 'amount', 'active']));
            }

            $this->audit->record('saison.preparation', $actor, $season, ['nom' => $season->name]);

            return $season;
        });
    }

    /** @param array<string, mixed> $input */
    public function updateSeason(User $actor, Season $season, array $input): void
    {
        $this->authorize($actor);
        $this->assertNotOver($season);
        $data = Validator::make($input, [
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after:starts_on', 'after_or_equal:today'],
        ])->validate();
        $name = $this->seasonName(Carbon::parse($data['starts_on'])->year, Carbon::parse($data['ends_on'])->year);

        DB::transaction(function () use ($actor, $season, $data, $name) {
            $others = Season::whereKeyNot($season->id)->lockForUpdate()->get();

            $overlaps = $others->contains(fn (Season $other): bool => $other->starts_on->toDateString() <= $data['ends_on']
                && $other->ends_on->toDateString() >= $data['starts_on']);

            if ($overlaps || $others->contains('name', $name)) {
                throw ValidationException::withMessages(['starts_on' => __('Ces dates chevauchent une autre saison.')]);
            }

            $season->update([...$data, 'name' => $name]);
            $this->audit->record('saison.modification', $actor, $season, $data);
        });
    }

    /** @param array<string, array{amount?: mixed, active?: mixed}> $fees par type de tarif */
    public function updateFees(User $actor, Season $season, array $fees): void
    {
        $this->authorize($actor);
        $this->assertNotOver($season);
        $rules = [];

        foreach (FeeType::cases() as $type) {
            $rules["fees.{$type->value}.amount"] = ['sometimes', 'required', 'integer', 'between:0,10000000'];
            $rules["fees.{$type->value}.active"] = ['sometimes', 'boolean'];
        }

        $data = Validator::make(['fees' => $fees], $rules)->validate()['fees'] ?? [];

        DB::transaction(function () use ($actor, $season, $data) {
            $changes = [];

            foreach ($data as $type => $values) {
                $fee = $season->fees()->firstOrNew(['type' => $type]);
                $before = $fee->only(['amount', 'active']);
                $fee->fill($values);

                if ($fee->isDirty()) {
                    $fee->save();
                    $changes[$type] = ['avant' => $before, 'apres' => $fee->only(['amount', 'active'])];
                }
            }

            if ($changes) {
                $this->audit->record('tarifs.modification', $actor, $season, $changes);
            }
        });
    }

    /** @return Collection<int, Model> */
    public function entries(ReferenceList $list, bool $onlyActive = false): Collection
    {
        return $list->model()::query()
            ->when($onlyActive, fn ($query) => $query->where('active', true))
            ->orderBy('position')->orderBy('id')->get();
    }

    /**
     * Ajoute ou modifie des lignes. Rien n'est supprimé : une ligne déjà utilisée
     * par un athlète ou un club se désactive.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function saveEntries(User $actor, ReferenceList $list, array $rows): void
    {
        $this->authorize($actor);
        $rows = array_map(function (array $row): array {
            $row = array_map(fn (mixed $value): mixed => is_string($value) ? Str::squish($value) : $value, $row);

            return array_map(fn (mixed $value): mixed => $value === '' ? null : $value, $row);
        }, array_values($rows));

        if ($list === ReferenceList::Regions) {
            $rows = array_map(fn (array $row): array => [...$row, 'code' => Str::upper((string) ($row['code'] ?? ''))], $rows);
        }

        $rules = ['rows' => ['array', 'max:200'], 'rows.*.id' => ['nullable', 'string', 'distinct'], 'rows.*.active' => ['boolean']];

        foreach ($list->rules() as $column => $columnRules) {
            $rules["rows.*.{$column}"] = $columnRules;
        }

        $rows = Validator::make(['rows' => $rows], $rules, $list === ReferenceList::CompetitionLevels ? ['rows.*.*.lte' => __('Une moins bonne place ne peut pas donner plus de points.')] : [])->validate()['rows'] ?? [];

        DB::transaction(function () use ($actor, $list, $rows) {
            $existing = $list->model()::query()->lockForUpdate()->get()->keyBy('id');
            $position = (int) $existing->max('position');
            $entries = clone $existing;
            $changes = [];

            foreach ($rows as $index => $row) {
                $id = $row['id'] ?? null;
                unset($row['id']);

                if ($id !== null && ! $existing->has($id)) {
                    throw ValidationException::withMessages(["rows.$index.id" => __('Cette ligne n\'existe plus.')]);
                }

                $entry = $id !== null ? $existing[$id] : new ($list->model())(['position' => ++$position, 'active' => true]);
                $entry->fill($row);
                $entries->put($id ?? "nouvelle-$index", $entry);
                $this->assertUnique($list, $entries, $entry, $index);
            }

            foreach ($entries as $entry) {
                if ($entry->isDirty()) {
                    $changes[] = $entry->getDirty();
                    $entry->save();
                }
            }

            if ($changes) {
                $this->audit->record('parametres.modification', $actor, null, ['liste' => $list->value, 'lignes' => $changes]);
            }
        });
    }

    /** @param Collection<array-key, Model> $entries */
    private function assertUnique(ReferenceList $list, Collection $entries, Model $entry, int $index): void
    {
        foreach ($list->uniqueKeys() as $columns) {
            $key = fn (Model $model): string => Str::lower(json_encode($model->only($columns), JSON_THROW_ON_ERROR));

            if ($entries->contains(fn (Model $other): bool => $other !== $entry && $key($other) === $key($entry))) {
                throw ValidationException::withMessages(["rows.$index.{$columns[0]}" => __('Cette valeur existe déjà dans la liste.')]);
            }
        }
    }

    private function seasonName(int $from, int $to): string
    {
        return $from === $to ? (string) $from : "$from-$to";
    }

    private function assertNotOver(Season $season): void
    {
        if ($season->isOver()) {
            throw ValidationException::withMessages(['season' => __('Une saison terminée ne se modifie plus.')]);
        }
    }

    private function authorize(User $actor): void
    {
        throw_unless($this->access->canConfigure($actor), AuthorizationException::class, __('Seul un administrateur modifie les paramètres.'));
    }
}
