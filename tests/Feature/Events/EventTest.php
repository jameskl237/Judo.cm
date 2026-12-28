<?php

namespace Tests\Feature\Events;

use App\Enums\EntryStatus;
use App\Enums\EventStatus;
use App\Enums\LicenceStatus;
use App\Enums\Role;
use App\Livewire\Events\Calendar;
use App\Livewire\Events\EntryForm;
use App\Livewire\Events\EventForm;
use App\Livewire\Events\EventShow;
use App\Models\AgeCategory;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\Club;
use App\Models\Entry;
use App\Models\Event;
use App\Models\Grade;
use App\Models\Licence;
use App\Models\Region;
use App\Models\Season;
use App\Models\User;
use App\Models\WeightCategory;
use App\Services\Events\EntryService;
use App\Services\Events\EventService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class EventTest extends TestCase
{
    use RefreshDatabase;

    private EventService $events;

    private EntryService $entries;

    private Club $club;

    private User $agent;

    private User $manager;

    private User $stranger;

    private Athlete $athlete;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2027-01-10 12:00');
        $this->seed(ReferenceDataSeeder::class);
        [$this->events, $this->entries] = [app(EventService::class), app(EntryService::class)];
        $this->club = Club::factory()->create(['name' => 'Club A']);
        $this->agent = User::factory()->role(Role::FederationAgent)->create();
        $this->manager = User::factory()->role(Role::ClubManager, $this->club->id)->create();
        $this->stranger = User::factory()->role(Role::ClubManager, Club::factory()->create()->id)->create();
        $this->athlete = $this->athlete('Ngo');
        $this->licence(['athlete_id' => $this->athlete->id]);
    }

    /** @param array<string, mixed> $attributes */
    private function athlete(string $name, array $attributes = []): Athlete
    {
        return Athlete::factory()->create(['club_id' => $this->club->id, 'last_name' => $name, 'grade_id' => Grade::firstWhere('name', '1er dan')->id, ...$attributes]);
    }

    /** @param array<string, mixed> $attributes */
    private function licence(array $attributes): Licence
    {
        $licence = (new Licence)->forceFill([
            'club_id' => $this->club->id, 'season_id' => Season::sole()->id, 'function' => 'athlete', 'amount' => 0, 'status' => LicenceStatus::Validated, ...$attributes,
        ]);
        $licence->save();

        return $licence;
    }

    private function weight(int $limit = 73): WeightCategory
    {
        return WeightCategory::firstWhere(['sex' => 'M', 'limit_kg' => $limit, 'is_over' => false]);
    }

    /** @param array<string, mixed> $changes @return array<string, mixed> */
    private function input(array $changes = []): array
    {
        return [
            'type' => 'competition', 'title' => 'Championnat national', 'region_id' => Region::firstWhere('code', 'CEN')->id, 'city' => 'Yaoundé',
            'venue' => 'Palais des sports', 'starts_on' => '2027-03-14', 'ends_on' => '2027-03-15', 'entry_deadline' => '2027-02-28',
            'categories' => [$this->weight()->id], ...$changes,
        ];
    }

    /** @param array<string, mixed> $changes */
    private function event(array $changes = []): Event
    {
        return $this->events->publish($this->agent, $this->events->create($this->agent, $this->input($changes)));
    }

    /** @return array<string, mixed> */
    private function choice(Event $event, ?Athlete $athlete = null): array
    {
        return ['video_consent' => true, 'entries' => [[
            'function' => 'athlete', 'athlete_id' => ($athlete ?? $this->athlete)->id, 'event_category_id' => $event->categories()->first()?->id,
        ]]];
    }

    private function enter(Event $event): Entry
    {
        return $this->entries->enter($this->manager, $event, $this->choice($event))->first();
    }

    private function assertInvalid(string $key, callable $action, string $message = ''): void
    {
        try {
            $action();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
            $this->assertStringContainsString($message, implode(' ', $e->errors()[$key]));

            return;
        }
        $this->fail("Une erreur sur $key était attendue");
    }

    public function test_a_draft_stays_private_until_it_is_published(): void
    {
        $event = $this->events->create($this->agent, $this->input());
        $this->get('/calendrier')->assertOk()->assertDontSee('Championnat national');
        $this->get("/calendrier/{$event->id}")->assertNotFound();
        $this->getJson("/api/v1/events/{$event->id}")->assertNotFound();
        $this->actingAs($this->manager)->get("/evenements/{$event->id}")->assertNotFound();
        $this->actingAs($this->agent)->get("/evenements/{$event->id}")->assertOk()->assertSee('Publier l’événement');

        $this->events->publish($this->agent, $event);
        $this->get('/calendrier')->assertSee('Championnat national')->assertSee('mars 2027');
        $this->get("/calendrier/{$event->id}")->assertOk()->assertSee('14–15 mars 2027')->assertSee('H −73 kg');
        $this->assertInvalid('status', fn () => $this->events->publish($this->agent, $event));
        $this->assertSame(['evenement.creation', 'evenement.publication'], AuditLog::where('subject_id', $event->id)->orderBy('id')->pluck('action')->all());
    }

    public function test_dates_and_categories_are_checked(): void
    {
        foreach ([
            'starts_on' => ['starts_on' => '2027-01-09'], 'ends_on' => ['ends_on' => '2027-03-13'], 'entry_deadline' => ['entry_deadline' => '2027-03-15'],
            'categories' => ['categories' => []], 'categories.0' => ['categories' => ['inconnue']], 'region_id' => ['region_id' => 'x'], 'title' => ['title' => ' '],
        ] as $key => $changes) {
            $this->assertInvalid($key, fn () => $this->events->create($this->agent, $this->input($changes)));
        }
        $this->assertInvalid('entry_deadline', fn () => $this->events->create($this->agent, $this->input(['entry_deadline' => ''])));
        $meeting = $this->events->create($this->agent, $this->input(['type' => 'meeting', 'entry_deadline' => '']));
        $this->assertSame([0, false], [$meeting->categories()->count(), $meeting->acceptsEntries()]);
    }

    public function test_changing_an_event_keeps_entries_and_a_frozen_copy_of_the_categories(): void
    {
        $event = $this->event();
        $entry = $this->enter($event);
        AgeCategory::query()->update(['min_age' => 90]);
        $this->assertSame(15, $event->categories()->sole()->min_age);

        $this->assertInvalid('categories', fn () => $this->events->update($this->agent, $event, ['categories' => [$this->weight(81)->id]]), '−73 kg');
        $this->events->update($this->agent, $event, ['title' => 'Nouveau titre', 'categories' => [$this->weight()->id, $this->weight(81)->id]]);
        $this->assertSame(['Nouveau titre', 2], [$event->refresh()->title, $event->categories()->count()]);
        $this->assertInvalid('type', fn () => $this->events->update($this->agent, $event, ['type' => 'seminar']));

        $this->entries->withdraw($this->manager, $entry);
        $this->events->update($this->agent, $event, ['categories' => [$this->weight(81)->id]]);
        $this->assertNull($entry->refresh()->event_category_id);
    }

    public function test_a_cancellation_needs_a_reason_warns_the_clubs_and_locks_everything(): void
    {
        $event = $this->event();
        $entry = $this->enter($event);
        $this->assertInvalid('reason', fn () => $this->events->cancel($this->agent, $event, ' '));
        $this->events->cancel($this->agent, $event, 'Salle fermée');
        $this->assertSame(['Événement annulé'], $this->manager->notifications->pluck('data.title')->all());
        $this->assertCount(0, $this->stranger->notifications);
        $this->get("/calendrier/{$event->id}")->assertSee('Salle fermée');
        $this->assertInvalid('status', fn () => $this->events->update($this->agent, $event, ['title' => 'x']));
        $this->assertInvalid('entries', fn () => $this->enter($event));
        $this->assertInvalid('entries', fn () => $this->entries->approve($this->agent, $event, [$entry->id]));
    }

    public function test_only_eligible_athletes_are_entered(): void
    {
        $event = $this->event(['min_grade_id' => Grade::firstWhere('name', '1er kyu')->id]);
        $cases = [
            'licence' => $this->athlete('Sanslicence'),
            'grade minimum' => $this->athlete('Bleu', ['grade_id' => Grade::firstWhere('name', '2e kyu')->id]),
            'âge' => $this->athlete('Femme', ['sex' => 'F']),
            'catégorie incompatible' => $this->athlete('Enfant', ['birth_date' => '2013-01-01']),
        ];
        foreach (['grade minimum', 'âge', 'catégorie incompatible'] as $reason) {
            $this->licence(['athlete_id' => $cases[$reason]->id]);
        }
        foreach ($cases as $reason => $athlete) {
            $this->assertInvalid('entries', fn () => $this->entries->enter($this->manager, $event, $this->choice($event, $athlete)), $reason);
        }

        // 14 ans aujourd'hui en janvier 2027, mais 15 ans dans l'année de l'événement.
        $young = $this->athlete('Jeune', ['birth_date' => '2012-12-01', 'guardian_name' => 'Parent']);
        $this->licence(['athlete_id' => $young->id]);
        $this->assertCount(1, $this->entries->enter($this->manager, $event, $this->choice($event, $young)));

        // Une seule personne refusée : rien n'est enregistré.
        $both = $this->choice($event);
        $both['entries'][] = $this->choice($event, $cases['licence'])['entries'][0];
        $this->assertInvalid('entries', fn () => $this->entries->enter($this->manager, $event, $both), 'Sanslicence');
        $this->assertSame(1, Entry::count());

        // La licence doit couvrir le jour de l'événement, pas celui de la demande.
        $later = $this->event(['starts_on' => '2027-10-01', 'ends_on' => '2027-10-01', 'title' => 'Saison suivante']);
        $this->assertInvalid('entries', fn () => $this->enter($later), 'licence');
    }

    public function test_the_video_clause_and_the_category_are_mandatory(): void
    {
        $event = $this->event();
        $this->assertInvalid('video_consent', fn () => $this->entries->enter($this->manager, $event, [...$this->choice($event), 'video_consent' => false]));
        $other = $this->event(['title' => 'Autre']);
        $wrong = $this->choice($other);
        $this->assertInvalid('entries', fn () => $this->entries->enter($this->manager, $event, $wrong), 'choisissez une catégorie');
        $this->assertInvalid('entries', fn () => $this->entries->enter($this->manager, $event, ['entries' => [], 'video_consent' => true]));
        $twice = $this->choice($event);
        $twice['entries'][] = $twice['entries'][0];
        $this->assertInvalid('entries', fn () => $this->entries->enter($this->manager, $event, $twice), 'déjà engagé');
        $this->assertNotNull($this->enter($event)->video_consented_at);
        $this->assertInvalid('entries', fn () => $this->enter($event), 'déjà engagé');
    }

    public function test_everything_closes_for_clubs_after_the_deadline_at_midnight_in_cameroon(): void
    {
        $event = $this->event();
        $entry = $this->enter($event);
        $this->travelTo('2027-02-28 22:30');
        $this->entries->withdraw($this->manager, $entry);
        $this->assertSame(EntryStatus::Withdrawn, $entry->refresh()->status);
        $again = $this->enter($event);
        $this->assertSame([$entry->id, EntryStatus::Pending], [$again->id, $again->status]);

        // 23 h 30 UTC : il est déjà le 1er mars à Douala.
        $this->travelTo('2027-02-28 23:30');
        $this->assertInvalid('entries', fn () => $this->entries->withdraw($this->manager, $again), 'fermés');
        $this->assertInvalid('entries', fn () => $this->enter($event), 'fermés');
        $this->actingAs($this->manager)->get("/evenements/{$event->id}")->assertOk()->assertDontSee('Retirer</button>', false);
        $this->entries->approve($this->agent, $event, [$again->id]);
        $this->assertSame(EntryStatus::Validated, $again->refresh()->status);
    }

    public function test_coaches_and_referees_are_entered_with_their_licence(): void
    {
        $seminar = $this->event(['type' => 'seminar', 'title' => 'Séminaire']);
        $coach = User::factory()->role(Role::Coach, $this->club->id)->create();
        $enter = fn (User $actor, string $function = 'coach') => $this->entries->enter($actor, $seminar, ['video_consent' => true, 'entries' => [['function' => $function, 'user_id' => $coach->id]]]);
        $this->assertInvalid('entries', fn () => $enter($this->manager), 'Aucune licence Coach');
        $this->licence(['user_id' => $coach->id, 'function' => 'coach']);
        $this->assertInvalid('entries', fn () => $enter($this->stranger), 'Aucune licence Coach');
        $this->assertInvalid('entries', fn () => $enter($this->manager, 'referee'));
        $this->assertNull($enter($this->manager)->first()->event_category_id);
        $this->assertInvalid('entries', fn () => $enter($this->manager), 'déjà engagé');
        $this->assertInvalid('entries', fn () => $this->enter($this->event(['type' => 'meeting'])), 'que des coachs');
    }

    public function test_the_federation_validates_refuses_and_publishes_the_list(): void
    {
        $event = $this->event();
        $entry = $this->enter($event);
        $this->assertInvalid('entries', fn () => $this->entries->publishList($this->agent, $event));

        // Contrôlé de nouveau : la licence a été refusée entre-temps.
        Licence::query()->update(['status' => LicenceStatus::Refused]);
        $this->assertInvalid('entries', fn () => $this->entries->approve($this->agent, $event, [$entry->id]), 'licence');
        Licence::query()->update(['status' => LicenceStatus::Validated]);
        $this->assertSame(1, $this->entries->approve($this->agent, $event, [$entry->id]));

        $this->get("/calendrier/{$event->id}")->assertDontSee('Ngo');
        $this->getJson("/api/v1/events/{$event->id}")->assertJsonCount(0, 'data.published_entries');
        $this->entries->publishList($this->agent, $event);
        $this->get("/calendrier/{$event->id}")->assertSee('Ngo')->assertSee('Club A');
        $this->getJson("/api/v1/events/{$event->id}")->assertJsonPath('data.published_entries.0.athlete.id', $this->athlete->id);

        $this->assertInvalid('reason', fn () => $this->entries->refuse($this->agent, $entry, ''));
        $this->entries->refuse($this->agent, $entry, 'Dossier incomplet');
        $this->get("/calendrier/{$event->id}")->assertDontSee('Ngo');
        $this->assertEqualsCanonicalizing(['Engagement validé', 'Engagement refusé'], $this->manager->notifications->pluck('data.title')->all());
        $this->assertSame(['Engagement à valider'], $this->agent->notifications->pluck('data.title')->all());
        $this->actingAs($this->agent)->get('/journal')->assertOk()->assertSee('Engagement refusé')->assertSee('Championnat national');
    }

    public function test_a_club_only_reaches_its_own_people(): void
    {
        $event = $this->event();
        $refused = AuthorizationException::class;
        $this->assertThrows(fn () => $this->entries->enter($this->stranger, $event, $this->choice($event)), $refused);
        $entry = $this->enter($event);
        $this->assertThrows(fn () => $this->entries->withdraw($this->stranger, $entry), $refused);
        $this->assertThrows(fn () => $this->entries->athleteCandidates($this->stranger, $event, $this->club->id), $refused);
        $this->actingAs($this->stranger)->get("/evenements/{$event->id}")->assertOk()->assertDontSee('Ngo');
        Livewire::test(EventShow::class, ['event' => $event])->call('withdraw', $entry->id)->assertNotFound();
        Livewire::test(EntryForm::class, ['event' => $event])->set('club_id', $this->club->id)->assertForbidden();
        Livewire::actingAs($this->manager)->test(EventShow::class, ['event' => $event])->set('selected', [$entry->id])->call('approve')->assertForbidden();
    }

    public function test_the_whole_path_on_the_web(): void
    {
        $form = Livewire::actingAs($this->agent)->test(EventForm::class)->assertSee('Seniors')->call('submit')->assertHasErrors(['title', 'categories']);
        $form->set($this->input())->call('submit')->assertHasNoErrors()->assertRedirect();
        $event = Event::sole();
        $this->get("/evenements/{$event->id}/modifier")->assertOk()->assertSee('Championnat national');
        Livewire::test(EventShow::class, ['event' => $event])->call('publish')->assertHasNoErrors()->assertSee('Engagements ouverts');

        $this->athlete('Sanslicence');
        $this->licence(['athlete_id' => $this->athlete('Apayer')->id, 'status' => LicenceStatus::Requested]);
        $this->actingAs($this->manager)->get('/evenements')->assertOk()->assertSee('Championnat national')->assertDontSee('Nouvel événement');
        Livewire::test(EntryForm::class, ['event' => $event])->assertSee('Ngo')->assertSee('Pas de licence valide')->assertSee('Demander une licence')->assertSee('Voir la licence')
            ->call('submit')->assertHasErrors(['entries', 'video_consent'])
            ->set("choices.{$this->athlete->id}", $event->categories()->sole()->id)->set('video_consent', true)->call('submit')->assertHasNoErrors()->assertRedirect();
        $entry = Entry::sole();
        $this->get("/evenements/{$event->id}")->assertSee('Ngo')->assertSee('Retirer')->assertDontSee('Valider la sélection');

        $show = Livewire::actingAs($this->agent)->test(EventShow::class, ['event' => $event])->assertSee('Valider la sélection')
            ->call('approve')->assertHasErrors('entries')->set('selected', [$entry->id])->call('approve')->assertHasNoErrors()
            ->call('publishList')->assertHasNoErrors()
            ->call('askRefusal', $entry->id)->call('refuse')->assertHasErrors('reason')->set('reason', 'Absent')->call('refuse')->assertSee('Motif : Absent');
        $show->call('askCancel')->set('reason', 'Reporté')->call('cancel')->assertHasNoErrors()->assertSee('Annulé');
        $this->assertSame(EventStatus::Cancelled, $event->refresh()->status);
    }

    public function test_the_calendar_filters(): void
    {
        $this->event();
        $this->event(['type' => 'seminar', 'title' => 'Séminaire arbitres', 'region_id' => Region::firstWhere('code', 'LIT')->id]);
        Livewire::test(Calendar::class)->assertSee('Championnat national')->assertSee('Séminaire arbitres')
            ->set('category', 'Seniors')->assertSee('Championnat national')->assertDontSee('Séminaire arbitres')->set('category', '')
            ->set('region', Region::firstWhere('code', 'LIT')->id)->assertDontSee('Championnat national')->set('region', '')
            ->set('type', 'seminar')->assertDontSee('Championnat national')->set('type', '')
            ->call('filter', 'passes')->assertDontSee('Championnat national');
        $this->getJson('/api/v1/events?type=seminar')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/events?category=Seniors&region=CEN&period=upcoming')->assertJsonCount(1, 'data');
    }

    public function test_the_whole_path_in_the_api(): void
    {
        $this->postJson('/api/v1/events', $this->input())->assertUnauthorized();
        $as = function (User $user): void {
            $this->app['auth']->forgetGuards();
            $this->withToken($user->createToken('t')->plainTextToken);
        };
        $as($this->manager);
        $this->postJson('/api/v1/events', $this->input())->assertForbidden();
        $as($this->agent);
        $id = $this->postJson('/api/v1/events', $this->input())->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');
        $this->patchJson("/api/v1/events/$id", ['venue' => 'INJS'])->assertOk()->assertJsonPath('data.venue', 'INJS')->assertJsonPath('data.title', 'Championnat national');
        $this->patchJson("/api/v1/events/$id", ['status' => 'published'])->assertOk()->assertJsonPath('data.accepts_entries', true);

        $as($this->manager);
        $event = Event::findOrFail($id);
        $entry = $this->postJson("/api/v1/events/$id/entries", $this->choice($event))->assertCreated()->assertJsonPath('data.0.status', 'pending')->json('data.0.id');
        $this->patchJson("/api/v1/entries/$entry", ['status' => 'validated'])->assertForbidden();
        $this->getJson("/api/v1/events/$id/entries")->assertJsonCount(1, 'data');
        $as($this->agent);
        $this->patchJson("/api/v1/entries/$entry", ['status' => 'validated'])->assertOk()->assertJsonPath('data.status', 'validated');
        $as($this->manager);
        $this->deleteJson("/api/v1/entries/$entry")->assertNoContent();
        $this->assertSame(EntryStatus::Withdrawn, Entry::sole()->status);
    }
}
