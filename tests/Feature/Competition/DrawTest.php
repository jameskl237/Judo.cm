<?php

namespace Tests\Feature\Competition;

use App\Enums\DrawFormat;
use App\Enums\DrawStatus;
use App\Enums\EntryStatus;
use App\Enums\EventStatus;
use App\Enums\Role;
use App\Livewire\Competition\Draws;
use App\Livewire\Competition\DrawScreen;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\Club;
use App\Models\Contest;
use App\Models\Draw;
use App\Models\Entry;
use App\Models\Event;
use App\Models\Region;
use App\Models\User;
use App\Models\WeighIn;
use App\Models\WeightCategory;
use App\Services\Competition\DrawReveal;
use App\Services\Competition\DrawService;
use App\Services\Competition\ProgressService;
use App\Services\Competition\ResultsService;
use App\Services\Events\CategoryChangeService;
use App\Services\Events\EntryService;
use App\Services\Events\EventService;
use App\Services\Events\WeighInService;
use App\Services\Identity\AuditJournal;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

/** Tirages : critères, essais, publication et retrait (CMP-01 à CMP-04, NF-09). */
class DrawTest extends TestCase
{
    use RefreshDatabase;

    private DrawService $draws;

    private User $agent;

    private User $manager;

    /** @var Collection<int, Club> */
    private Collection $clubs;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2027-03-01 12:00');
        $this->seed(ReferenceDataSeeder::class);
        $this->draws = app(DrawService::class);
        $this->agent = User::factory()->role(Role::FederationAgent)->create();
        $this->clubs = Club::factory()->count(4)->create();
        $this->clubs[0]->update(['name' => 'Club Bonanjo']);
        $this->manager = User::factory()->role(Role::ClubManager, $this->clubs[0]->id)->create();
        $events = app(EventService::class);
        $this->event = $events->publish($this->agent, $events->create($this->agent, [
            'type' => 'competition', 'title' => 'Championnat national', 'region_id' => Region::firstWhere('code', 'CEN')->id, 'city' => 'Yaoundé',
            'starts_on' => '2027-03-14', 'ends_on' => '2027-03-15', 'entry_deadline' => '2027-03-05',
            'categories' => WeightCategory::where('sex', 'M')->whereIn('limit_kg', [73, 81, 100])->pluck('id')->all(),
        ]));
        $this->travelTo('2027-03-13 09:00');
    }

    private function category(int $limit = 73): string
    {
        return $this->event->categories()->where(['limit_kg' => $limit, 'is_over' => false])->firstOrFail()->id;
    }

    /** @return Collection<int, Entry> */
    private function athletes(int $count, int $limit = 73, bool $weighed = true, ?Club $club = null, EntryStatus $status = EntryStatus::Validated): Collection
    {
        return Collection::times($count, function (int $n) use ($limit, $weighed, $club, $status): Entry {
            $club ??= $this->clubs[$n % 4];
            $entry = (new Entry)->forceFill([
                'event_id' => $this->event->id, 'event_category_id' => $this->category($limit), 'club_id' => $club->id, 'function' => 'athlete', 'video_consented_at' => now(),
                'athlete_id' => Athlete::factory()->create(['club_id' => $club->id, 'sex' => 'M', 'last_name' => "Judoka$n", 'first_name' => 'N'.Athlete::count()])->id, 'status' => $status,
            ]);
            $entry->save();
            if ($weighed) {
                (new WeighIn)->forceFill(['entry_id' => $entry->id, 'event_category_id' => $entry->event_category_id, 'weighed_by_id' => $this->agent->id, 'weight_kg' => $limit - 1, 'decision' => 'compliant'])->save();
            }

            return $entry;
        });
    }

    private function draw(int $limit = 73, array $input = []): Draw
    {
        return $this->draws->generate($this->agent, $this->event, $this->category($limit), $input);
    }

    private function assertInvalid(string $key, callable $action): void
    {
        try {
            $action();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());

            return;
        }
        $this->fail("Une erreur sur $key était attendue");
    }

    public function test_only_validated_and_weighed_athletes_are_drawn(): void
    {
        $this->assertInvalid('draw', fn () => $this->draw());
        $drawn = $this->athletes(8);
        $this->athletes(1, weighed: false);
        $this->athletes(1, status: EntryStatus::Disqualified);
        $this->athletes(1, status: EntryStatus::AwaitingPayment);
        $this->athletes(2, limit: 81);

        $draw = $this->draw();
        $this->assertSame(DrawFormat::Elimination, $draw->format);
        $first = $draw->contests()->where('round', 8)->get();
        $this->assertEqualsCanonicalizing($drawn->pluck('id')->all(), [...$first->pluck('white_entry_id'), ...$first->pluck('blue_entry_id')]);
        $this->assertSame(11, $draw->contests()->whereNotNull('number')->count());
        $this->assertSame(DrawFormat::Pool, $this->draw(81)->format);
    }

    public function test_the_federation_sets_the_criteria_and_past_draws_keep_theirs(): void
    {
        $this->athletes(7);
        $draw = $this->draw();
        $input = ['pool_max' => 4, 'groups_max' => 12, 'seeds' => 8, 'separate_clubs' => true, 'separate_regions' => true];
        $this->event = $this->draws->configure($this->agent, $this->event, $input);
        $this->draws->configure($this->agent, $this->event, $input);
        $this->assertSame(1, AuditLog::where('action', 'tirage.criteres')->count());
        $this->assertSame(5, $draw->refresh()->settings['pool_max']);
        $this->assertSame(DrawFormat::Groups, $this->draw()->format);
        $this->assertInvalid('groups_max', fn () => $this->draws->configure($this->agent, $this->event, [...$input, 'groups_max' => 4]));
        $this->assertInvalid('pool_max', fn () => $this->draws->configure($this->agent, $this->event, [...$input, 'pool_max' => 1]));
        $this->assertInvalid('seeds', fn () => $this->draws->configure($this->agent, $this->event, [...$input, 'seeds' => 5]));
    }

    public function test_a_format_can_be_imposed_if_there_are_enough_athletes(): void
    {
        $this->athletes(4);
        $this->assertSame(DrawFormat::Elimination, $this->draw(input: ['format' => 'elimination'])->format);
        $this->assertInvalid('format', fn () => $this->draw(input: ['format' => 'groups']));
        $this->assertInvalid('format', fn () => $this->draw(input: ['format' => 'walkover']));
        $this->athletes(7);
        $this->assertInvalid('format', fn () => $this->draw(input: ['format' => 'pool']));
    }

    public function test_seeds_follow_the_order_given_by_the_federation(): void
    {
        $entries = $this->athletes(8);
        $draw = $this->draw(input: ['seeds' => [$entries[5]->id, $entries[2]->id]]);
        $this->assertSame([$entries[5]->id => 1, $entries[2]->id => 2], collect($draw->seeds())->sort()->all());
        $half = fn (Entry $entry): int => intdiv($draw->contests()->where('round', 8)->where(fn ($query) => $query
            ->where('white_entry_id', $entry->id)->orWhere('blue_entry_id', $entry->id))->sole()->position - 1, 2);
        $this->assertSame([0, 1], [$half($entries[5]), $half($entries[2])]);
        $this->assertInvalid('seeds', fn () => $this->draw(input: ['seeds' => [...$entries->pluck('id'), 'neuf']]));
        $this->assertInvalid('seeds.0', fn () => $this->draw(input: ['seeds' => [$this->athletes(1, 81)[0]->id]]));
    }

    public function test_a_draft_is_redrawn_freely_but_every_try_is_logged(): void
    {
        $this->athletes(6);
        $first = $this->draw();
        $second = $this->draw();
        $this->assertNotSame($first->seed, $second->seed);
        $this->assertModelMissing($first);
        $this->assertSame(0, Contest::where('draw_id', $first->id)->count());
        $this->assertEqualsCanonicalizing([$first->seed, $second->seed], AuditLog::where('action', 'tirage.generation')->get()->pluck('details.graine')->all());
        $this->assertInvalid('draw', fn () => $this->draws->publish($this->agent, $first));
    }

    public function test_a_published_draw_is_frozen_verified_and_public(): void
    {
        $this->athletes(6);
        $draw = $this->draw();
        $this->get("/calendrier/{$this->event->id}/tirages")->assertOk()->assertSee('Aucun tirage publié');
        $this->getJson("/api/v1/competitions/{$this->event->id}/draws")->assertOk()->assertJsonCount(0, 'data');

        $draw = $this->draws->publish($this->agent, $draw);
        $this->assertTrue($this->draws->verify($draw->fresh()));
        $this->assertInvalid('draw', fn () => $this->draw());
        $this->assertInvalid('draw', fn () => $this->draws->publish($this->agent, $draw));
        $this->assertSame('Tirage publié', $this->manager->notifications()->sole()->data['title']);
        $log = AuditLog::where('action', 'tirage.publication')->sole();
        $this->assertSame($draw->fingerprint, $log->details['empreinte']);
        $this->assertSame(['Seniors · H −73 kg · Championnat national'], array_values(app(AuditJournal::class)->subjects(collect([$log]))));

        $this->get($this->manager->notifications()->sole()->data['url'])->assertOk()->assertSee('Judoka1')->assertSee($draw->fingerprint)->assertSee('Vainqueur combat');
        $this->get("/calendrier/{$this->event->id}")->assertSee('Voir les tirages');
        $this->getJson("/api/v1/competitions/{$this->event->id}/draws")->assertOk()->assertJsonPath('data.0.fingerprint', $draw->fingerprint)->assertJsonCount($draw->contests()->count(), 'data.0.contests');
    }

    public function test_any_change_in_the_database_is_detected(): void
    {
        $this->athletes(6);
        $draw = $this->draws->publish($this->agent, $this->draw());
        $contest = $draw->contests()->whereNotNull('white_entry_id')->whereNotNull('blue_entry_id')->first();
        $contest->forceFill(['white_entry_id' => $contest->blue_entry_id, 'blue_entry_id' => $contest->white_entry_id])->save();
        $this->assertFalse($this->draws->verify($draw->fresh()));
        $contest->forceFill(['white_entry_id' => $contest->blue_entry_id, 'blue_entry_id' => $contest->white_entry_id])->save();
        $this->assertTrue($this->draws->verify($draw->fresh()));

        // Un athlète qui avance dans le tableau ne change pas le tirage.
        $draw->contests()->where('round', 2)->sole()->forceFill(['white_entry_id' => $contest->white_entry_id])->save();
        $this->assertTrue($this->draws->verify($draw->fresh()));
        $draw->forceFill(['seed' => 'autre'])->save();
        $this->assertFalse($this->draws->verify($draw->fresh()));
    }

    public function test_a_published_draw_changes_only_with_a_reason_and_stays_on_record(): void
    {
        $this->athletes(6);
        $draw = $this->draws->publish($this->agent, $this->draw());
        $this->assertInvalid('reason', fn () => $this->draws->withdraw($this->agent, $draw, '  '));
        $this->draws->withdraw($this->agent, $draw, 'Erreur de pesée');
        $this->assertSame([DrawStatus::Withdrawn, 'Erreur de pesée', $this->agent->id], [$draw->refresh()->status, $draw->withdrawal_reason, $draw->withdrawn_by_id]);
        $this->assertGreaterThan(0, $draw->contests()->count());
        $this->assertSame('Erreur de pesée', AuditLog::where('action', 'tirage.retrait')->sole()->details['motif']);
        $this->assertSame(2, $this->manager->notifications()->count());
        $this->get("/calendrier/{$this->event->id}/tirages?categorie={$this->category()}")->assertOk()->assertDontSee('Judoka1');

        $this->draws->publish($this->agent, $this->draw());
        $this->assertSame(2, Draw::count());
        $this->get("/calendrier/{$this->event->id}/tirages")->assertSee('Judoka1');
    }

    public function test_a_draft_is_not_published_when_the_athletes_have_changed(): void
    {
        $entries = $this->athletes(6);
        $draw = $this->draw();
        app(EntryService::class)->refuse($this->agent, $entries[0], 'Licence retirée');
        $this->assertTrue($this->draws->isOutdated($draw));
        $this->assertInvalid('draw', fn () => $this->draws->publish($this->agent, $draw));
        $this->draws->publish($this->agent, $this->draw());
    }

    public function test_weigh_ins_refusals_and_fees_cannot_silently_change_a_published_draw(): void
    {
        $entries = $this->athletes(6);
        $late = $this->athletes(1, weighed: false)[0];
        $heavier = $this->athletes(1, 81, weighed: false)[0];
        $this->event->forceFill(['category_change_fee' => 5000])->save();
        $payable = app(WeighInService::class)->record($this->agent, $heavier, ['weight' => '72', 'change' => true]);
        $this->assertTrue($payable->fresh()->awaitsPayment());
        $draw = $this->draws->publish($this->agent, $this->draw());

        $weigh = fn (Entry $entry, string $weight, array $more = []) => app(WeighInService::class)->record($this->agent, $entry, ['weight' => $weight, ...$more]);
        $this->assertInvalid('weight', fn () => $weigh($late, '72'));
        $this->assertInvalid('weight', fn () => $weigh($entries[0], '80', ['change' => true]));
        $this->assertInvalid('weight', fn () => $weigh($heavier, '71', ['change' => true]));
        $this->assertInvalid('entries', fn () => app(EntryService::class)->refuse($this->agent, $entries[0], 'x'));
        $this->assertFalse($payable->fresh()->awaitsPayment());

        // Un paiement déjà parti arrive après la publication : à rembourser, le tirage ne bouge pas.
        app(CategoryChangeService::class)->markAsPaid($payable);
        $this->assertSame(EntryStatus::AwaitingPayment, $heavier->refresh()->status);
        $this->assertSame(1, AuditLog::where('action', 'pesee.paiement_a_rembourser')->count());
        $this->assertFalse($this->draws->isOutdated($draw));

        // Une autre catégorie reste libre ; après le retrait, tout redevient possible.
        $weigh($this->athletes(1, 100, weighed: false)[0], '95');
        $this->draws->withdraw($this->agent, $draw, 'Retardataire');
        $weigh($late, '72');
        $this->assertCount(7, $this->draw()->entrants);
    }

    public function test_a_drawn_category_stays_open(): void
    {
        $entries = $this->athletes(1);
        $this->draws->withdraw($this->agent, $this->draws->publish($this->agent, $this->draw()), 'x');
        app(EntryService::class)->refuse($this->agent, $entries[0], 'x');
        $kept = $this->event->categories()->where('limit_kg', '!=', 73)->pluck('weight_category_id')->all();
        $this->assertInvalid('categories', fn () => app(EventService::class)->update($this->agent, $this->event, ['categories' => $kept]));
    }

    public function test_drafts_cancelled_and_finished_events_have_no_draw(): void
    {
        $this->athletes(6);
        $draw = $this->draws->publish($this->agent, $this->draw());
        $this->event->forceFill(['status' => EventStatus::Cancelled])->save();
        $this->assertInvalid('draw', fn () => $this->draws->withdraw($this->agent, $draw, 'x'));
        $this->get("/calendrier/{$this->event->id}/tirages")->assertSee('Aucun tirage publié');
        $this->event->forceFill(['status' => EventStatus::Published])->save();
        $this->travelTo('2027-03-17 09:00');
        $this->assertInvalid('draw', fn () => $this->draws->generateMissing($this->agent, $this->event));
        // Une fois l'événement terminé, le tirage reste consultable.
        $this->get("/calendrier/{$this->event->id}/tirages")->assertSee('Judoka1');
    }

    public function test_the_screen_draws_publishes_and_withdraws(): void
    {
        $entries = $this->athletes(6, club: $this->clubs[0]);
        $this->athletes(3, 81);
        $this->athletes(1, weighed: false);
        $page = Livewire::actingAs($this->agent)->test(Draws::class, ['event' => $this->event])
            ->assertSet('category', $this->category())->assertSee('Pas encore de tirage')->assertSee('1 athlète validé mais pas pesé')
            ->set("ranks.{$entries[3]->id}", '2')->call('generate')->assertHasErrors('seeds')
            ->set("ranks.{$entries[1]->id}", '1')->call('generate')->assertHasNoErrors()
            ->assertSee('Quarts de finale')->assertSee('Bronze 1')->assertSee('TS1')->assertSee('Club Bonanjo (6 engagés) : deux athlètes peuvent se rencontrer dès les quarts de finale.');
        $draft = Draw::sole();
        $page->call('generate')->call('publish', $draft->id)->assertHasErrors('draw');
        $draw = Draw::sole();
        $this->assertCount(2, $draw->seeds());
        $page->call('publish', $draw->id)->assertHasNoErrors()->assertSee('donne le même tableau')->assertDontSee('Relancer')
            ->call('withdraw', $draw->id)->assertHasErrors('reason')
            ->set('reason', 'Erreur de tête de série')->call('withdraw', $draw->id)->assertHasNoErrors()->assertSee('Tirages retirés')->assertSee('Erreur de tête de série')
            ->call('generateMissing')->assertHasNoErrors()->call('select', $this->category(81))->assertSee('Poule unique')
            ->set('settings.pool_max', '2')->call('saveSettings')->assertHasNoErrors()
            ->set('settings.pool_max', '50')->call('saveSettings')->assertHasErrors('pool_max');
        $this->assertSame(2, Draw::current()->count());
        $this->assertSame(2, $this->event->refresh()->draw_settings['pool_max']);
    }

    public function test_every_format_is_displayed(): void
    {
        foreach ([[1, null, 'Vainqueur sans combat'], [3, 'elimination', 'médaille sans combat'], [5, null, 'Poule unique'], [6, 'groups', '1er de la poule A'], [8, null, 'Repêchage 2'], [17, null, 'Huitièmes de finale']] as [$count, $format, $text]) {
            Entry::query()->update(['status' => EntryStatus::Withdrawn]);
            Draw::query()->delete();
            $this->athletes($count);
            $this->draws->publish($this->agent, $this->draw(input: ['format' => $format]));
            $this->get("/calendrier/{$this->event->id}/tirages")->assertOk()->assertSee($text);
            Livewire::actingAs($this->agent)->test(Draws::class, ['event' => $this->event])->assertSee($text)->assertSee('donne le même tableau');
        }
    }

    public function test_the_draw_ends_with_the_winner_and_a_gold_medal(): void
    {
        $url = "/calendrier/{$this->event->id}/tirages";
        // Le favori gagne tous ses combats : pas d'égalité dans la poule.
        $finish = fn (Contest $contest, string $favourite) => $contest->forceFill(['state' => 'finished', 'winner_entry_id' => $contest->blue_entry_id === $favourite ? $favourite : $contest->white_entry_id, 'win_reason' => 'ippon', 'finished_at' => now()])->save();

        foreach ([[1, null], [2, 'elimination'], [3, 'pool']] as [$count, $format]) {
            Entry::query()->update(['status' => EntryStatus::Withdrawn]);
            Draw::query()->delete();
            $this->athletes($count);
            $draw = $this->draws->publish($this->agent, $this->draw(input: ['format' => $format]));
            $contests = $draw->contests()->get();
            $favourite = $contests->first()->white_entry_id;
            if ($count > 1) {
                $contests->skip(1)->each(fn (Contest $contest) => $finish($contest, $favourite));
                $this->get($url)->assertOk()->assertSee('À déterminer')->assertDontSee('Médaille d’or');
                $this->get("$url/impression")->assertOk()->assertSee('WINNER');
                $finish($contests->first(), $favourite);
            }
            $champion = app(ProgressService::class)->champion($draw->fresh());
            $this->assertSame($favourite, $champion?->id);
            $this->get($url)->assertOk()->assertSeeInOrder(['Winner', $champion->person_name, 'Médaille d’or'])->assertDontSee('À déterminer');
            $this->get("$url/impression")->assertOk()->assertSeeInOrder([mb_strtoupper($champion->athlete->last_name).' '.$champion->athlete->first_name, 'WINNER']);
        }
    }

    public function test_each_bronze_final_ends_with_its_winner_and_a_bronze_medal(): void
    {
        $this->athletes(8);
        $draw = $this->draws->publish($this->agent, $this->draw(input: ['format' => 'elimination']));
        $url = "/calendrier/{$this->event->id}/tirages";
        $bronzes = $draw->contests()->where('phase', 'bronze')->orderBy('position')->get();
        $this->assertCount(2, $bronzes);
        $this->get($url)->assertOk()->assertDontSee('Médaille de bronze');

        // Blanc gagne la première finale de bronze, bleu la seconde.
        $entries = $draw->contests()->where('round', 8)->where('phase', 'bracket')->get()->flatMap(fn (Contest $contest): array => [$contest->white, $contest->blue])->values();
        $winners = [$entries[0], $entries[3]];
        foreach ($bronzes as $i => $bronze) {
            $bronze->forceFill(['white_entry_id' => $entries[2 * $i]->id, 'blue_entry_id' => $entries[2 * $i + 1]->id, 'winner_entry_id' => $winners[$i]->id, 'state' => 'finished', 'win_reason' => 'ippon', 'finished_at' => now()])->save();
        }

        $this->get($url)->assertOk()->assertDontSee('Médaille d’or')
            ->assertSeeInOrder(['Winner', $winners[0]->person_name, 'Médaille de bronze', 'Winner', $winners[1]->person_name, 'Médaille de bronze']);
        $names = array_map(fn (Entry $entry): string => mb_strtoupper($entry->athlete->last_name).' '.$entry->athlete->first_name, $winners);
        $this->get("$url/impression")->assertOk()->assertSeeInOrder(['WINNER', $names[0], 'WINNER', $names[1], 'Résultats', '3.', $names[0], '3.', $names[1]]);
    }

    public function test_the_draw_ends_with_every_final_place(): void
    {
        $url = "/calendrier/{$this->event->id}/tirages";

        foreach ([[8, 'elimination', [1, 2, 3, 3, 5, 5, 7, 7]], [5, 'pool', [1, 2, 3, 3, 5]]] as [$count, $format, $places]) {
            Entry::query()->update(['status' => EntryStatus::Withdrawn]);
            Draw::query()->delete();
            $this->athletes($count);
            $draw = $this->draws->publish($this->agent, $this->draw(input: ['format' => $format]));
            $this->get($url)->assertOk()->assertDontSee('Classement final');

            // Le plus petit engagement gagne toujours : une poule sans égalité.
            while ($contest = $draw->contests()->where('state', 'pending')->whereNotNull('white_entry_id')->whereNotNull('blue_entry_id')->first()) {
                $contest->forceFill(['state' => 'finished', 'winner_entry_id' => min($contest->white_entry_id, $contest->blue_entry_id), 'win_reason' => 'ippon', 'finished_at' => now()])->save();
                app(ProgressService::class)->advance($draw->id);
            }

            $ranking = app(ResultsService::class)->standing($draw->fresh())['places'];
            $this->assertSame($places, array_column($ranking, 'place'));
            $this->get($url)->assertOk()->assertSeeInOrder(['Classement final', ...array_map(fn (array $row): string => $row['entry']->person_name, $ranking)]);
            $sheet = $this->get("$url/impression")->assertOk();
            if ($format === 'elimination') {
                $sheet->assertSeeInOrder(['Résultats', ...array_merge(...array_map(fn (array $row): array => ["{$row['place']}.", mb_strtoupper($row['entry']->athlete->last_name).' '.$row['entry']->athlete->first_name], $ranking))]);
            } else {
                preg_match_all('/font-size="3.40" font-weight="800"[^>]*>(\d)</', $sheet->getContent(), $column);
                $this->assertEqualsCanonicalizing($places, array_map(intval(...), $column[1]));
            }
        }
    }

    public function test_the_api_draws_publishes_and_withdraws(): void
    {
        $this->athletes(6);
        $url = "/api/v1/competitions/{$this->event->id}";
        $this->postJson("$url/draws", [])->assertUnauthorized();
        Sanctum::actingAs($this->manager);
        $this->postJson("$url/draws", ['event_category_id' => $this->category()])->assertForbidden();
        Sanctum::actingAs($this->agent);
        $this->putJson("$url/draw-settings", ['pool_max' => 3, 'seeds' => 4, 'separate_clubs' => true, 'separate_regions' => false])->assertOk()->assertJsonPath('data.pool_max', 3);
        $this->postJson("$url/draws", ['event_category_id' => 'x'])->assertUnprocessable();
        $id = $this->postJson("$url/draws", ['event_category_id' => $this->category()])->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');
        $this->postJson("/api/v1/draws/$id/publish")->assertOk()->assertJsonPath('data.status', 'published');
        $this->postJson("/api/v1/draws/$id/withdraw")->assertUnprocessable();
        $this->postJson("/api/v1/draws/$id/withdraw", ['reason' => 'Erreur'])->assertNoContent();
    }

    public function test_the_animated_draw_replays_the_published_places(): void
    {
        $entries = $this->athletes(6);
        $this->athletes(4, 81);
        $draw = $this->draw(73, ['seeds' => [$entries[2]->id, $entries[0]->id]]);
        $pool = $this->draw(81);
        $url = "/ecrans/{$this->event->id}/tirage";
        // Un brouillon ne se montre jamais au public.
        $this->get("$url?categorie={$this->category()}")->assertOk()->assertDontSee('Judoka1');

        $this->draws->publish($this->agent, $draw);
        $this->draws->publish($this->agent, $pool);
        $reveal = app(DrawReveal::class)->of($draw->fresh());
        $this->assertTrue($reveal['tree']);
        $this->assertSame([$entries[2]->id, $entries[0]->id], array_column(array_slice($reveal['order'], 0, 2), 'id'));
        $this->assertEqualsCanonicalizing($entries->pluck('id')->all(), array_column($reveal['order'], 'id'));
        // Six athlètes, huit places : les deux têtes de série sont exemptes.
        $this->assertSame(['Exempt', 'Exempt'], array_column(array_slice($reveal['order'], 0, 2), 'place'));
        $slots = collect($reveal['boxes'])->map(fn (array $box): array => array_map(fn (array $slot): ?string => $slot['entry']?->id, $box['slots']))->all();
        $this->assertSame($draw->contests()->where('round', 8)->orderBy('position')->get()->map(fn (Contest $contest): array => [$contest->white_entry_id, $contest->blue_entry_id])->all(), $slots);
        $reveal = app(DrawReveal::class)->of($pool->fresh());
        $this->assertSame([false, 1, 4], [$reveal['tree'], count($reveal['boxes']), count($reveal['order'])]);

        Livewire::test(DrawScreen::class, ['event' => $this->event])->assertSee('Enchaîner toutes les catégories')
            ->call('open', $this->category(), true)->assertSee('Lancer le tirage')->assertSee('Catégorie suivante')
            ->call('next')->assertSet('category', $this->category(81))->assertSet('chain', true)->assertDontSee('Catégorie suivante')
            ->call('next')->assertSet('category', '')->assertDontSee('Lancer le tirage');

        // Retiré pendant l'affichage : l'écran revient à la liste.
        $screen = Livewire::test(DrawScreen::class, ['event' => $this->event])->call('open', $this->category());
        $this->draws->withdraw($this->agent, $draw->fresh(), 'Erreur de pesée');
        $screen->call('$refresh')->assertDontSee('Lancer le tirage')->assertDontSee('Judoka1');
    }

    public function test_the_animated_draw_covers_pools_with_a_bracket_and_a_single_athlete(): void
    {
        $this->draws->configure($this->agent, $this->event, [...DrawService::DEFAULTS, 'groups_max' => 12]);
        $this->athletes(8);
        $this->athletes(1, 81);
        $reveal = app(DrawReveal::class)->of($this->draw());
        $this->assertSame([false, ['Poule A', 'Poule B']], [$reveal['tree'], array_column($reveal['boxes'], 'title')]);
        // Une place par poule, à tour de rôle.
        $this->assertSame(['Poule A', 'Poule B', 'Poule A', 'Poule B'], array_column(array_slice($reveal['order'], 0, 4), 'place'));
        $this->assertCount(8, array_unique(array_column($reveal['order'], 'id')));

        $alone = app(DrawReveal::class)->of($this->draw(81));
        $this->assertSame([false, ['Vainqueur sans combat']], [$alone['tree'], array_column($alone['order'], 'place')]);
    }
}
