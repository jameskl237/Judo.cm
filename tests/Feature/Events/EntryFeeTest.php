<?php

namespace Tests\Feature\Events;

use App\Enums\EntryStatus;
use App\Enums\EventType;
use App\Enums\LicenceStatus;
use App\Enums\Role;
use App\Livewire\Events\EntryForm;
use App\Livewire\Events\EventForm;
use App\Livewire\Events\EventShow;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\Club;
use App\Models\Entry;
use App\Models\EntryFee;
use App\Models\Event;
use App\Models\Fee;
use App\Models\Grade;
use App\Models\Licence;
use App\Models\Payment;
use App\Models\Region;
use App\Models\Season;
use App\Models\User;
use App\Models\WeightCategory;
use App\Services\Events\EntryFeeService;
use App\Services\Events\EntryService;
use App\Services\Events\EventService;
use App\Services\Payments\PaymentService;
use App\Services\Payments\SimulatedGateway;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Frais d'engagement (EVT-07), pour chaque type d'événement. */
class EntryFeeTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;

    private User $manager;

    private User $coach;

    private Club $club;

    /** @var array<string, Athlete> */
    private array $athletes = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2027-01-10 12:00');
        $this->seed(ReferenceDataSeeder::class);
        $this->club = Club::factory()->create(['name' => 'Club A']);
        $this->agent = User::factory()->role(Role::FederationAgent)->create();
        $this->manager = User::factory()->role(Role::ClubManager, $this->club->id)->create();
        $this->coach = User::factory()->role(Role::Coach, $this->club->id)->create(['last_name' => 'Kouam']);
        foreach (['Ngo', 'Abena'] as $name) {
            $this->athletes[$name] = Athlete::factory()->create(['club_id' => $this->club->id, 'last_name' => $name, 'sex' => 'M', 'birth_date' => '2000-01-01', 'grade_id' => Grade::firstWhere('name', '1er kyu')->id]);
            $this->licence(['athlete_id' => $this->athletes[$name]->id, 'function' => 'athlete']);
        }
        $this->licence(['user_id' => $this->coach->id, 'function' => 'coach']);
    }

    /** @param array<string, mixed> $holder */
    private function licence(array $holder): void
    {
        (new Licence)->forceFill([...$holder, 'club_id' => $this->club->id, 'season_id' => Season::sole()->id, 'amount' => 0, 'status' => LicenceStatus::Validated])->save();
    }

    /** @return array<string, mixed> */
    private function input(EventType $type, ?int $fee = 5000): array
    {
        return [
            'type' => $type->value, 'title' => $type->label(), 'region_id' => Region::firstWhere('code', 'CEN')->id, 'city' => 'Yaoundé',
            'starts_on' => '2027-03-14', 'ends_on' => '2027-03-14', 'entry_deadline' => '2027-02-28', 'entry_fee' => $fee,
            'categories' => $type === EventType::Competition ? [WeightCategory::firstWhere(['sex' => 'M', 'limit_kg' => 73])->id] : [],
        ];
    }

    private function event(EventType $type = EventType::Competition, ?int $fee = 5000): Event
    {
        $service = app(EventService::class);

        return $service->publish($this->agent, $service->create($this->agent, $this->input($type, $fee)));
    }

    private function enter(Event $event, string ...$people): void
    {
        app(EntryService::class)->enter($this->manager, $event, ['video_consent' => true, 'entries' => array_map(fn (string $name): array => $name === 'coach'
            ? ['function' => 'coach', 'user_id' => $this->coach->id]
            : ['function' => 'athlete', 'athlete_id' => $this->athletes[$name]->id, 'event_category_id' => $event->categories()->first()?->id], $people)]);
    }

    private function pay(Event $event, ?string $key = null): Payment
    {
        return app(EntryFeeService::class)->pay($this->manager, $event, $this->club->id, ['operator' => 'mtn', 'phone' => '670000000'], $key);
    }

    private function answer(Payment $payment, bool $succeeded = true): void
    {
        app(PaymentService::class)->handleCallback(app(SimulatedGateway::class)->callback($payment, $succeeded));
    }

    /** @return array<string, string> nom => statut */
    private function statuses(): array
    {
        return Entry::with(['athlete', 'user'])->get()->mapWithKeys(fn (Entry $entry) => [($entry->athlete ?? $entry->user)->last_name => $entry->status->value])->sortKeys()->all();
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

    public function test_one_payment_covers_all_the_entries_of_the_club(): void
    {
        $event = $this->event();
        $this->enter($event, 'Ngo', 'Abena', 'coach');
        // Dans une compétition, seul l'athlète paie.
        $this->assertSame(['Abena' => 'unpaid', 'Kouam' => 'pending', 'Ngo' => 'unpaid'], $this->statuses());
        $this->assertSame(['Engagement à valider'], $this->agent->notifications->pluck('data.title')->all());
        $this->assertInvalid('entries', fn () => app(EntryService::class)->approve($this->agent, $event, Entry::where('status', 'unpaid')->pluck('id')->all()));

        $payment = $this->pay($event);
        $this->assertSame([10000, $this->club->id], [$payment->amount, $payment->payer_club_id]);
        $this->assertInvalid('payment', fn () => $this->pay($event));
        $this->answer($payment, false);
        $this->assertSame('unpaid', $this->statuses()['Ngo']);

        $payment = $this->pay($event);
        $this->assertSame(1, EntryFee::count());
        $this->answer($payment);
        $this->answer($payment);
        $this->assertSame(['Abena' => 'pending', 'Kouam' => 'pending', 'Ngo' => 'pending'], $this->statuses());
        $this->assertContains('2 engagements à valider', $this->agent->notifications()->get()->pluck('data.title'));
        $this->assertDatabaseMissing('audit_logs', ['action' => 'engagement.paiement_a_rembourser']);
        $this->assertInvalid('payment', fn () => $this->pay($event));
        $this->assertSame(3, app(EntryService::class)->approve($this->agent, $event, Entry::pluck('id')->all()));
    }

    public function test_each_type_of_event(): void
    {
        // [athlète admis, statut du coach quand il y a des frais]
        foreach ([[EventType::Competition, true, 'pending'], [EventType::DanExam, true, 'unpaid'], [EventType::Seminar, true, 'unpaid'], [EventType::Meeting, false, 'unpaid']] as [$type, $athletes, $coach]) {
            $event = $this->event($type);
            $this->enter($event, 'coach');
            $this->assertSame($coach, $event->entries()->sole()->status->value, $type->value);
            if (! $athletes) {
                $this->assertInvalid('entries', fn () => $this->enter($event, 'Ngo'));

                continue;
            }
            $this->enter($event, 'Ngo');
            $this->answer($this->pay($event));
            app(EntryService::class)->approve($this->agent, $event, $event->entries()->pluck('id')->all());
            app(EntryService::class)->publishList($this->agent, $event);
            $this->get("/calendrier/{$event->id}")->assertOk()->assertSee('Ngo')->assertDontSee('Kouam')->assertSee('5 000 FCFA par '.($type === EventType::Competition ? 'athlète' : 'personne'));
            $this->actingAs($this->agent)->get("/evenements/{$event->id}")->assertOk()->assertSee('Frais payés');
            $this->actingAs($this->manager)->get("/evenements/{$event->id}/engager")->assertOk()->assertSee('Abena');
        }
        $free = $this->event(EventType::Seminar, null);
        $this->enter($free, 'Ngo');
        $this->assertSame(EntryStatus::Pending, $free->entries()->sole()->status);
    }

    public function test_the_dan_exam_checks_the_licence_and_the_grade(): void
    {
        $event = $this->event(EventType::DanExam);
        app(EventService::class)->update($this->agent, $event, ['min_grade_id' => Grade::firstWhere('name', '1er dan')->id]);
        $this->assertInvalid('entries', fn () => $this->enter($event, 'Ngo'));
        app(EventService::class)->update($this->agent, $event, ['min_grade_id' => null]);
        Licence::query()->update(['status' => LicenceStatus::Requested]);
        $this->assertInvalid('entries', fn () => $this->enter($event, 'Ngo'));
    }

    public function test_the_amount_is_frozen_and_the_deadline_closes_the_payment(): void
    {
        $event = $this->event();
        $this->enter($event, 'Ngo');
        app(EventService::class)->update($this->agent, $event, ['entry_fee' => 8000]);
        $this->enter($event, 'Abena');
        $payment = $this->pay($event);
        $this->assertSame(13000, $payment->amount);
        $this->travelTo('2027-03-01 08:00');
        $this->assertInvalid('payment', fn () => $this->pay($event));
        // L'argent demandé à temps est accepté.
        $this->answer($payment);
        $this->assertSame(['Abena' => 'pending', 'Ngo' => 'pending'], $this->statuses());
    }

    public function test_a_late_answer_only_covers_its_own_entries_and_reports_a_refund(): void
    {
        $event = $this->event();
        $this->enter($event, 'Ngo');
        $late = $this->pay($event);
        $this->enter($event, 'Abena');
        $this->travel(16)->minutes();
        $both = $this->pay($event);
        $this->answer($late);
        $this->assertSame(['Abena' => 'unpaid', 'Ngo' => 'pending'], $this->statuses());
        $this->answer($both);
        $this->assertSame(['Abena' => 'pending', 'Ngo' => 'pending'], $this->statuses());
        $this->assertRefunds(1);
        $this->assertContains('Frais à rembourser', $this->agent->notifications->pluck('data.title'));

        // Retiré puis engagé de nouveau : les frais déjà payés restent acquis.
        app(EntryService::class)->withdraw($this->manager, Entry::firstWhere('athlete_id', $this->athletes['Ngo']->id));
        $this->enter($event, 'Ngo');
        $this->assertSame('pending', $this->statuses()['Ngo']);
    }

    private function assertRefunds(int $expected): void
    {
        $this->assertSame($expected, AuditLog::where('action', 'engagement.paiement_a_rembourser')->count());
    }

    public function test_an_event_cancelled_during_the_payment_reports_a_refund(): void
    {
        $event = $this->event();
        $this->enter($event, 'Ngo');
        $payment = $this->pay($event);
        app(EventService::class)->cancel($this->agent, $event, 'Salle fermée');
        $this->answer($payment);
        $this->assertSame('unpaid', $this->statuses()['Ngo']);
        $this->assertRefunds(1);
    }

    public function test_the_whole_path_on_the_web(): void
    {
        Fee::where('type', 'competition_entry')->update(['amount' => 5000, 'active' => true]);
        Livewire::actingAs($this->agent)->test(EventForm::class)->assertSet('entry_fee', '5000')->set('type', 'dan_exam')->assertSet('entry_fee', '')
            ->set([...$this->input(EventType::DanExam), 'entry_fee' => '50'])->call('submit')->assertHasErrors('entry_fee')
            ->set('entry_fee', '15000')->call('submit')->assertHasNoErrors();
        $event = app(EventService::class)->publish($this->agent, Event::sole());

        Livewire::actingAs($this->manager)->test(EntryForm::class, ['event' => $event])->assertSee('Cochez les athlètes')->assertSee('15 000 FCFA par personne')
            ->set("choices.{$this->athletes['Ngo']->id}", true)->set("choices.{$this->athletes['Abena']->id}", true)->set('video_consent', true)
            ->call('submit')->assertHasNoErrors()->assertRedirect(route('events.show', [$event, 'payer' => 'club-'.$this->club->id]));
        Livewire::test(EventShow::class, ['event' => $event])->assertSee('2 engagements à payer · 30 000 FCFA')
            ->call('askPayment', 'club-'.$this->club->id)->call('pay')->assertHasErrors('phone')
            ->set('phone', '670000000')->call('pay')->assertHasNoErrors()->assertSee('En attente de la réponse')
            ->call('simulate', true)->assertHasNoErrors()->assertDontSee('engagements à payer')->assertSee('30 000 FCFA')->assertSee('Reçu 2027-');
        $this->assertSame(['Abena' => 'pending', 'Ngo' => 'pending'], $this->statuses());
        $this->get('/paiements?q=Abena&paiement='.Payment::sole()->id)->assertOk()->assertSee('Engagement · Passage de DAN');
        $this->get(Payment::sole()->receipt_url)->assertOk()->assertSee('30 000 FCFA');

        $stranger = User::factory()->role(Role::ClubManager, Club::factory()->create()->id)->create();
        Livewire::actingAs($stranger)->test(EventShow::class, ['event' => $event])->assertDontSee('Reçu 2027-')->set('paying', 'club-'.$this->club->id)->call('pay')->assertForbidden();
    }

    public function test_the_api(): void
    {
        $event = $this->event();
        $this->enter($event, 'Ngo');
        $url = "/api/v1/events/{$event->id}/entries/payment";
        $body = ['club_id' => $this->club->id, 'operator' => 'orange', 'phone' => '690000000'];
        $this->postJson($url, $body)->assertUnauthorized();
        $this->withToken($this->manager->createToken('t')->plainTextToken);
        $id = $this->withHeader('Idempotency-Key', 'abc')->postJson($url, $body)->assertStatus(202)->assertJsonPath('data.amount', 5000)->json('data.id');
        $this->answer(Payment::sole());
        $this->postJson($url, $body)->assertStatus(202)->assertJsonPath('data.id', $id)->assertJsonPath('data.status', 'confirmed');
        $this->getJson("/api/v1/events/{$event->id}/entries")->assertJsonPath('data.0.fee_amount', 5000);
        $this->assertThrows(fn () => app(EntryFeeService::class)->pay($this->coach, $event, $this->club->id, []), AuthorizationException::class);
    }
}
