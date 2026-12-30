<?php

namespace App\Services\Competition;

use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Models\Draw;
use App\Models\Entry;
use App\Models\Event;
use App\Models\EventCategory;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Têtes de série automatiques (CMP-03) : les places de l'édition précédente, du premier aux septièmes.
 * Règle de la fédération : sans édition précédente sur la plateforme, elles se placent à la main.
 */
class SeedingService
{
    /** Choix de l'agent : aucune reprise, tout à la main. */
    public const MANUAL = 'aucune';

    /** Dernière place reprise ; au-delà, le hasard. */
    private const LAST_PLACE = 7;

    /** Quart du tableau de chaque tête de série : 1 et 8, 4 et 5, puis 3 et 6, 2 et 7. */
    private const QUARTERS = [1 => 0, 8 => 0, 4 => 1, 5 => 1, 3 => 2, 6 => 2, 2 => 3, 7 => 3];

    public function __construct(private ResultsService $results, private DrawService $draws) {}

    /** L'édition choisie par l'agent, sinon la dernière du même nom. */
    public function previous(Event $event): ?Event
    {
        $chosen = $this->draws->settings($event)['previous'];

        return match ($chosen) {
            self::MANUAL => null,
            null => $this->sameName($event),
            default => $this->candidates($event)->firstWhere('id', $chosen),
        };
    }

    public function sameName(Event $event): ?Event
    {
        return $this->candidates($event)->first(fn (Event $other): bool => self::name($other) === self::name($event));
    }

    /** Compétitions terminées avant celle-ci, la plus récente d'abord. @return Collection<int, Event> */
    public function candidates(Event $event): Collection
    {
        return Event::where(['type' => EventType::Competition, 'status' => EventStatus::Published])->whereKeyNot($event->id)
            ->whereDate('ends_on', '<', $event->starts_on->toDateString())->whereDate('ends_on', '<', Event::today())
            ->orderByDesc('starts_on')->orderByDesc('id')->limit(100)->get()->toBase();
    }

    /**
     * Les têtes de série de cette catégorie, dans l'ordre. Un absent laisse son rang au suivant.
     *
     * @return array<string, int> engagement => place à l'édition précédente
     */
    public function places(Event $event, EventCategory $category): array
    {
        $settings = $this->draws->settings($event);
        $previous = $settings['seeds'] ? $this->previous($event) : null;
        $draw = $previous ? Draw::published()->with(['event', 'contests.white', 'contests.blue'])->where('event_id', $previous->id)
            ->whereRelation('category', 'weight_category_id', $category->weight_category_id)->latest('id')->first() : null;
        $standing = $draw ? $this->results->standing($draw) : null;

        if (! ($standing['complete'] ?? false)) {
            return [];
        }

        $entries = $this->draws->eligible($event)->where('event_category_id', $category->id)->get()->keyBy('athlete_id');
        $seeds = [];

        foreach ($standing['places'] as ['place' => $place, 'entry' => $old]) {
            if ($place <= self::LAST_PLACE && $entry = $entries->get($old->athlete_id)) {
                $seeds[] = ['entry' => $entry, 'place' => $place];
            }
        }

        if ($settings['separate_clubs']) {
            $seeds = $this->separate($seeds);
        }

        return collect($seeds)->take($settings['seeds'])->mapWithKeys(fn (array $seed): array => [$seed['entry']->id => $seed['place']])->all();
    }

    /**
     * Deux ex æquo, comme les deux troisièmes, échangent leur rang si cela éloigne des athlètes d'un même club.
     *
     * @param  list<array{entry: Entry, place: int}>  $seeds
     * @return list<array{entry: Entry, place: int}>
     */
    private function separate(array $seeds): array
    {
        for ($i = 0; $i < count($seeds) - 1; $i++) {
            if ($seeds[$i]['place'] !== $seeds[$i + 1]['place']) {
                continue;
            }

            $swapped = $seeds;
            [$swapped[$i], $swapped[$i + 1]] = [$seeds[$i + 1], $seeds[$i]];

            if ($this->meetings($swapped, $i + 1) < $this->meetings($seeds, $i + 1)) {
                $seeds = $swapped;
            }

            $i++;
        }

        return $seeds;
    }

    /** Rencontres possibles avant la finale entre coéquipiers, jusqu'à ce rang ; dans un même quart, elles pèsent plus. @param list<array{entry: Entry, place: int}> $seeds */
    private function meetings(array $seeds, int $last): int
    {
        $weight = 0;

        for ($b = 1; $b <= $last; $b++) {
            for ($a = 0; $a < $b; $a++) {
                if ($seeds[$a]['entry']->club_id === $seeds[$b]['entry']->club_id) {
                    [$first, $second] = [self::QUARTERS[$a + 1] ?? -1, self::QUARTERS[$b + 1] ?? -2];
                    $weight += $first === $second ? 100 : (intdiv($first, 2) === intdiv($second, 2) ? 1 : 0);
                }
            }
        }

        return $weight;
    }

    /** « Championnat national 2027 » et « 2e édition du Championnat national » ont le même nom. */
    private static function name(Event $event): string
    {
        $words = preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($event->title)), -1, PREG_SPLIT_NO_EMPTY);
        $ignored = ['edition', 'de', 'du', 'des', 'la', 'le', 'les', 'l', 'd'];

        return implode(' ', array_filter($words, fn (string $word): bool => ! in_array($word, $ignored, true) && ! preg_match('/^\d+(e|er|ere|eme|nd|nde|st|rd|th)?$/', $word)));
    }
}
