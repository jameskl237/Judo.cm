<?php

namespace Tests\Feature\Competition;

use App\Enums\EntryStatus;
use App\Enums\Role;
use App\Livewire\Competition\Draws;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\Contest;
use App\Models\Draw;
use App\Models\Entry;
use App\Models\Event;
use App\Models\Region;
use App\Models\User;
use App\Models\WeighIn;
use App\Models\WeightCategory;
use App\Services\Competition\DrawService;
use App\Services\Competition\ProgressService;
use App\Services\Competition\ResultsService;
use App\Services\Competition\SeedingService;
use App\Services\Events\EventService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Têtes de série d'après l'édition précédente (CMP-03). */
class SeedingTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;

    private DrawService $draws;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2027-03-14 09:00');
        $this->seed(ReferenceDataSeeder::class);
        $this->agent = User::factory()->role(Role::FederationAgent)->create();
        $this->draws = app(DrawService::class);
    }

    private function competition(string $title, string $day): Event
    {
        $this->travelTo("$day 09:00");
        $events = app(EventService::class);

        return $events->publish($this->agent, $events->create($this->agent, [
            'type' => 'competition', 'title' => $title, 'region_id' => Region::first()->id, 'city' => 'Yaoundé', 'starts_on' => $day, 'ends_on' => $day, 'entry_deadline' => $day,
            'categories' => [WeightCategory::where(['sex' => 'M', 'limit_kg' => 73, 'is_over' => false])->sole()->id],
        ]));
    }

    private function athlete(?Club $club = null): Athlete
    {
        return Athlete::factory()->for($club ?? Club::factory())->create(['sex' => 'M', 'birth_date' => '2000-01-01']);
    }

    private function enter(Event $event, Athlete $athlete): Entry
    {
        $category = $event->categories()->sole();
        $entry = (new Entry)->forceFill([
            'event_id' => $event->id, 'event_category_id' => $category->id, 'club_id' => $athlete->club_id, 'athlete_id' => $athlete->id,
            'function' => 'athlete', 'status' => EntryStatus::Validated, 'video_consented_at' => now(),
        ]);
        $entry->save();
        (new WeighIn)->forceFill(['entry_id' => $entry->id, 'event_category_id' => $category->id, 'weighed_by_id' => $this->agent->id, 'weight_kg' => 72, 'decision' => 'compliant'])->save();

        return $entry;
    }

    /** Joue l'édition ; le blanc gagne. @return list<array{int, Athlete}> place et athlète */
    private function edition(string $title, string $day, int $count = 8): array
    {
        $event = $this->competition($title, $day);
        foreach (range(1, $count) as $n) {
            $this->enter($event, $this->athlete());
        }
        $draw = $this->draws->publish($this->agent, $this->draws->generate($this->agent, $event, $event->categories()->sole()->id));

        while ($contest = Contest::where(['draw_id' => $draw->id, 'state' => 'pending'])->whereNotNull('white_entry_id')->whereNotNull('blue_entry_id')->orderBy('number')->first()) {
            $contest->forceFill(['state' => 'finished', 'winner_entry_id' => $contest->white_entry_id, 'win_reason' => 'ippon', 'called_at' => now(), 'finished_at' => now()])->save();
            app(ProgressService::class)->advance($draw->id);
        }

        return array_map(fn (array $row): array => [$row['place'], $row['entry']->athlete], app(ResultsService::class)->standing($draw->fresh())['places']);
    }

    /** @return array<string, int> athlète => tête de série */
    private function seeds(Draw $draw): array
    {
        $athletes = Entry::where('event_id', $draw->event_id)->pluck('athlete_id', 'id');
        $seeds = collect($draw->seeds())->mapWithKeys(fn (int $seed, string $entry): array => [$athletes[$entry] => $seed])->all();
        asort($seeds);

        return $seeds;
    }

    /** Quart du tableau de huit ou seize où se trouve cet athlète. */
    private function quarter(Draw $draw, Athlete $athlete): int
    {
        $first = $draw->contests->where('phase.value', 'bracket')->max('round');
        $contest = $draw->contests->where('round', $first)->first(fn (Contest $contest): bool => $contest->phase->value === 'bracket' && in_array($athlete->id, [$contest->white?->athlete_id, $contest->blue?->athlete_id], true));

        return intdiv(($contest->position - 1) * 8, $first);
    }

    public function test_the_first_edition_is_seeded_by_hand(): void
    {
        $event = $this->competition('Championnat national 2027', '2027-03-14');
        foreach (range(1, 6) as $n) {
            $entries[] = $this->enter($event, $this->athlete());
        }
        $page = Livewire::actingAs($this->agent)->test(Draws::class, ['event' => $event])->assertSee('Pas d’édition précédente')->assertSet('ranks', []);
        $page->set("ranks.{$entries[4]->id}", '1')->call('generate')->assertHasNoErrors();
        $this->assertSame([$entries[4]->id => 1], Draw::sole()->seeds());
    }

    public function test_last_year_places_become_the_seeds(): void
    {
        $places = $this->edition('Championnat national 2027', '2027-03-14');
        $this->assertSame([1, 2, 3, 3, 5, 5, 7, 7], array_column($places, 0));
        $this->edition('Coupe du Cameroun 2027', '2027-06-01', 3);
        $event = $this->competition('2e édition du Championnat National 2028', '2028-03-12');
        // Tous reviennent, avec quatre nouveaux.
        foreach ([...array_column($places, 1), ...array_map(fn () => $this->athlete(), range(1, 4))] as $athlete) {
            $this->enter($event, $athlete);
        }

        $page = Livewire::actingAs($this->agent)->test(Draws::class, ['event' => $event])->assertSee('Proposées d’après les places de Championnat national 2027')->assertSee('place précédente : 1');
        $page->call('generate')->assertHasNoErrors();
        $draw = Draw::where('event_id', $event->id)->sole();
        $this->assertSame(array_map(fn (array $row): string => $row[1]->id, $places), array_keys($this->seeds($draw)));
        [$first, $second, $third, $other] = array_map(fn (array $row): int => $this->quarter($draw, $row[1]), array_slice($places, 0, 4));
        // Premier et deuxième dans deux moitiés ; les deux troisièmes dans les deux quarts restants.
        $this->assertNotSame(intdiv($first, 2), intdiv($second, 2));
        $this->assertCount(4, array_unique([$first, $second, $third, $other]));

        // L'agent change d'avis, puis reprend la proposition.
        $page->set('ranks', [])->call('generate');
        $this->assertSame([], Draw::where('event_id', $event->id)->sole()->seeds());
        $page->call('propose')->call('generate');
        $this->assertCount(8, Draw::where('event_id', $event->id)->sole()->seeds());
    }

    public function test_an_absent_medallist_leaves_the_rank_to_the_next(): void
    {
        $places = array_column($this->edition('Championnat national', '2027-03-14'), 1);
        $event = $this->competition('Championnat national', '2028-03-12');
        foreach ([$places[5], $places[1], $places[2], ...array_map(fn () => $this->athlete(), range(1, 5))] as $athlete) {
            $this->enter($event, $athlete);
        }
        // Le bouton « Tirer les catégories restantes » suit la même règle.
        $this->draws->generateMissing($this->agent, $event);
        $this->assertSame([$places[1]->id => 1, $places[2]->id => 2, $places[5]->id => 3], $this->seeds(Draw::where('event_id', $event->id)->sole()));
    }

    public function test_the_agent_chooses_the_edition_or_none(): void
    {
        $places = array_column($this->edition('Tournoi de Douala', '2027-03-14'), 1);
        $old = Event::sole();
        $event = $this->competition('Coupe du Littoral', '2028-03-12');
        foreach ($places as $athlete) {
            $this->enter($event, $athlete);
        }
        $category = $event->categories()->sole();
        $seeding = app(SeedingService::class);
        $this->assertSame([], $seeding->places($event, $category));

        $page = Livewire::actingAs($this->agent)->test(Draws::class, ['event' => $event])->set('settings.previous', $old->id)->call('saveSettings')->assertHasNoErrors();
        $this->assertCount(8, $page->get('ranks'));
        $page->set('settings.seeds', '4')->call('saveSettings');
        $this->assertCount(4, $page->get('ranks'));
        $page->set('settings.previous', SeedingService::MANUAL)->call('saveSettings')->assertSet('ranks', []);
        $this->assertThrows(fn () => $this->draws->configure($this->agent, $event, [...$this->draws->settings($event), 'previous' => $event->id]), ValidationException::class);
    }

    public function test_tied_seeds_of_the_champion_club_go_to_the_other_half(): void
    {
        $places = array_column($this->edition('Championnat national', '2027-03-14'), 1);
        // Le second des deux troisièmes rejoint le club du champion.
        $places[3]->forceFill(['club_id' => $places[0]->club_id])->save();
        $event = $this->competition('Championnat national', '2028-03-12');
        foreach ($places as $athlete) {
            $this->enter($event, $athlete->fresh());
        }
        $draw = $this->draws->generate($this->agent, $event, $event->categories()->sole()->id);
        $this->assertSame([1, 3, 4], [$this->seeds($draw)[$places[0]->id], $this->seeds($draw)[$places[3]->id], $this->seeds($draw)[$places[2]->id]]);
        $this->assertNotSame(intdiv($this->quarter($draw, $places[0]), 2), intdiv($this->quarter($draw, $places[3]), 2));
    }

    public function test_clubmates_are_shared_between_the_pools(): void
    {
        $event = $this->competition('Championnat national', '2027-03-14');
        $this->draws->configure($this->agent, $event, [...DrawService::DEFAULTS, 'groups_max' => 12]);
        [$two, $three] = [Club::factory()->create(), Club::factory()->create()];
        foreach ([$two, $two, $three, $three, $three, null, null, null] as $club) {
            $this->enter($event, $this->athlete($club));
        }

        foreach (range(1, 5) as $try) {
            $draw = $this->draws->generate($this->agent, $event->refresh(), $event->categories()->sole()->id)->load(['contests.white', 'contests.blue']);
            $pools = $draw->contests->whereNotNull('pool')->groupBy('pool')->map(fn ($contests) => $contests->flatMap(fn (Contest $contest): array => [$contest->white, $contest->blue])->unique('id')->countBy('club_id'));
            // Deux du même club : jamais la même poule. Trois : deux dans une poule, un dans l'autre.
            $this->assertSame([1, 1], $pools->map(fn ($clubs): int => $clubs[$two->id] ?? 0)->values()->all());
            $this->assertEqualsCanonicalizing([1, 2], $pools->map(fn ($clubs): int => $clubs[$three->id] ?? 0)->values()->all());
        }
    }
}
