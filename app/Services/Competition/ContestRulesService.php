<?php

namespace App\Services\Competition;

use App\Enums\EventStatus;
use App\Models\AgeCategory;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\User;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Règles de combat par catégorie d'âge, sans toucher au code (CMP-16). Une valeur vide suit les règles communes de config/contest.php. */
class ContestRulesService
{
    /** Valeurs réglables et leurs bornes. golden_minutes : 0 pour aucun golden score. */
    public const FIELDS = [
        'minutes' => [1, 10], 'golden_minutes' => [0, 10], 'yuko_seconds' => [1, 60], 'waza_ari_seconds' => [1, 60], 'ippon_seconds' => [1, 60], 'shido_limit' => [2, 4],
    ];

    public function __construct(private AccessService $access, private AuditLogger $audit, private ScheduleService $schedule) {}

    /** Les règles d'une catégorie, chaque valeur vide remplacée par la règle commune. @return array<string, int|null> */
    public function for(?AgeCategory $age): array
    {
        return [...config('contest'), ...($age->contest_rules ?? [])];
    }

    /**
     * Les combats déjà commencés gardent leurs règles. Une durée changée demande de refaire la répartition des compétitions
     * à venir ; celle qui a commencé garde son ordre.
     *
     * @param  array<string, array<string, mixed>>  $rows  identifiant de la catégorie d'âge => valeurs, vides pour la règle commune
     */
    public function save(User $actor, array $rows): void
    {
        throw_unless($this->access->canConfigure($actor), AuthorizationException::class, __('Seul un administrateur modifie les paramètres.'));
        $rules = ['rules' => ['array'], 'rules.*' => ['array']];
        $names = [
            'minutes' => __('durée'), 'golden_minutes' => __('golden score'), 'yuko_seconds' => __('yuko'), 'waza_ari_seconds' => __('waza-ari'), 'ippon_seconds' => __('ippon'), 'shido_limit' => __('shido'),
        ];
        $labels = [];

        foreach (self::FIELDS as $field => [$min, $max]) {
            $rules["rules.*.{$field}"] = ['nullable', 'integer', "between:{$min},{$max}"];
            $labels["rules.*.{$field}"] = $names[$field];
        }

        $rows = array_map(fn (mixed $row): mixed => is_array($row) ? array_map(fn (mixed $value): mixed => is_string($value) && trim($value) === '' ? null : $value, $row) : $row, $rows);
        $rows = Validator::make(['rules' => $rows], $rules, [], $labels)->validate()['rules'] ?? [];

        DB::transaction(function () use ($actor, $rows) {
            $ages = AgeCategory::query()->lockForUpdate()->get()->keyBy('id');
            $changes = [];
            $durations = [];

            foreach ($rows as $id => $row) {
                $age = $ages[$id] ?? throw ValidationException::withMessages(['rules' => __('Cette ligne n\'existe plus.')]);
                $before = $age->contest_rules ?? [];
                $after = [];

                foreach (array_keys(self::FIELDS) as $field) {
                    $value = array_key_exists($field, $row) ? $row[$field] : ($before[$field] ?? null);
                    if ($value !== null) {
                        $after[$field] = (int) $value;
                    }
                }

                // L'ordre des clés rendues par la base n'est pas garanti.
                if ($before == $after) {
                    continue;
                }

                $age->contest_rules = $after ?: null;
                $holds = $this->for($age);

                if ($holds['yuko_seconds'] >= $holds['waza_ari_seconds'] || $holds['waza_ari_seconds'] >= $holds['ippon_seconds']) {
                    throw ValidationException::withMessages(["rules.{$id}.ippon_seconds" => __('L\'immobilisation donne yuko, puis waza-ari, puis ippon : les durées doivent augmenter.')]);
                }

                $age->save();
                $changes[$age->name] = ['avant' => $before, 'apres' => $after];

                if (($before['minutes'] ?? null) !== ($after['minutes'] ?? null)) {
                    $durations[] = $id;
                }
            }

            if ($durations) {
                $this->expirePlans($durations);
            }

            if ($changes) {
                $this->audit->record('parametres.modification', $actor, null, ['liste' => 'regles-combat', 'lignes' => $changes]);
            }
        });
    }

    /** @param list<string> $ages */
    private function expirePlans(array $ages): void
    {
        $affected = EventCategory::whereNull('contest_minutes')->whereHas('weightCategory', fn ($query) => $query->whereIn('age_category_id', $ages))->select('event_id');

        Event::whereNotNull('contests_planned_at')->where('status', EventStatus::Published)->whereDate('ends_on', '>=', Event::today())->whereIn('id', $affected)->lockForUpdate()->get()
            ->reject(fn (Event $event): bool => $this->schedule->contests($event)->whereNotNull('called_at')->exists())
            ->each(fn (Event $event) => $event->forceFill(['contests_planned_at' => null])->save());
    }
}
