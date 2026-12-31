<?php

namespace Tests\Feature\Events;

use App\Enums\EntryStatus;
use App\Enums\Role;
use App\Enums\WeighInDecision;
use App\Livewire\Events\EventShow;
use App\Livewire\Events\EventStaff;
use App\Livewire\Events\WeighIns;
use App\Livewire\Search;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\Club;
use App\Models\Entry;
use App\Models\Event;
use App\Models\Payment;
use App\Models\Region;
use App\Models\User;
use App\Models\WeighIn;
use App\Models\WeightCategory;
use App\Services\Events\CategoryChangeService;
use App\Services\Events\DesignationService;
use App\Services\Events\EventService;
use App\Services\Events\WeighInService;
use App\Services\Identity\AccountService;
use App\Services\Payments\PaymentService;
use App\Services\Payments\SimulatedGateway;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Désignations (EVT-09), pesée (EVT-10) et recherche publique (ATH-10). */
class CompetitionPreparationTest extends TestCase
{
    use RefreshDatabase;

    private User $president;

    private User $agent;

    private User $staff;

    private User $manager;

    private Club $club;

    private Event $event;

    private Entry $entry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2027-03-01 12:00');
        $this->seed(ReferenceDataSeeder::class);
        $this->president = User::factory()->role(Role::President)->create();
        $this->agent = User::factory()->role(Role::FederationAgent)->create();
        $this->staff = User::factory()->role(Role::TechnicalStaff)->create(['last_name' => 'Pesage']);
        $this->club = Club::factory()->create(['name' => 'Club Bonanjo', 'city' => 'Douala']);
        $this->manager = User::factory()->role(Role::ClubManager, $this->club->id)->create();
        $this->event = $this->event('Championnat national');
        $athlete = Athlete::factory()->create(['club_id' => $this->club->id, 'last_name' => 'Ngo', 'sex' => 'M']);
        $this->entry = (new Entry)->forceFill([
            'event_id' => $this->event->id, 'event_category_id' => $this->category(73), 'club_id' => $this->club->id, 'athlete_id' => $athlete->id,
            'function' => 'athlete', 'status' => EntryStatus::Validated, 'video_consented_at' => now(),
        ]);
        $this->entry->save();
        $this->travelTo('2027-03-13 09:00');
    }

    private function event(string $title, bool $publish = true): Event
    {
        $service = app(EventService::class);
        $event = $service->create($this->agent, [
            'type' => 'competition', 'title' => $title, 'region_id' => Region::firstWhere('code', 'CEN')->id, 'city' => 'Yaoundé',
            'starts_on' => '2027-03-14', 'ends_on' => '2027-03-15', 'entry_deadline' => '2027-03-05',
            'categories' => WeightCategory::where('sex', 'M')->whereIn('limit_kg', [73, 81, 100])->pluck('id')->all(),
        ]);

        return $publish ? $service->publish($this->agent, $event) : $event;
    }

    private function category(int $limit): string
    {
        return $this->event->categories()->where(['limit_kg' => $limit, 'is_over' => false])->sole()->id;
    }

    private function designate(User $user, string $role = 'technical_staff', ?Event $event = null): void
    {
        app(DesignationService::class)->designate($this->president, $event ?? $this->event, ['user_id' => $user->id, 'role' => $role, 'position' => 'Responsable de la pesée']);
        $user->unsetRelation('roleAssignments');
    }

    /** @param array<string, mixed> $decision */
    private function weigh(string $weight, array $decision = [], ?User $user = null): WeighIn
    {
        return app(WeighInService::class)->record($user ?? $this->staff, $this->entry, ['weight' => $weight, ...$decision]);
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

    public function test_the_president_designates_active_accounts_that_have_the_role(): void
    {
        $this->assertThrows(fn () => app(DesignationService::class)->designate($this->agent, $this->event, ['user_id' => $this->staff->id, 'role' => 'technical_staff']), AuthorizationException::class);
        $referee = User::factory()->role(Role::Referee)->create();
        $this->assertInvalid('user_id', fn () => $this->designate($referee));
        $this->assertInvalid('role', fn () => $this->designate($this->manager, 'club_manager'));
        $this->designate($this->staff);
        $this->designate($referee, 'referee');
        $this->assertInvalid('user_id', fn () => $this->designate($this->staff));
        $this->assertSame(2, $this->event->designations()->count());
        $this->assertSame(['Vous êtes désigné'], $this->staff->notifications->pluck('data.title')->all());
        $this->actingAs($referee->fresh())->get('/mes-designations')->assertOk()->assertSee('Championnat national')->assertDontSee('Pesée</a>', false);
        $this->get("/evenements/{$this->event->id}/pesee")->assertForbidden();
    }

    public function test_a_draft_warns_people_only_when_it_is_published(): void
    {
        $draft = $this->event('Coupe', publish: false);
        $this->designate($this->staff, event: $draft);
        $this->assertCount(0, $this->staff->notifications()->get());
        $this->actingAs($this->staff)->get('/mes-designations')->assertOk()->assertDontSee('Coupe');
        app(EventService::class)->publish($this->agent, $draft);
        $this->assertCount(1, $this->staff->notifications()->get());
    }

    public function test_the_staff_weighs_only_in_its_own_event_and_while_designated(): void
    {
        $refused = AuthorizationException::class;
        $url = "/evenements/{$this->event->id}/pesee";
        $this->designate($this->staff, event: $this->event('Autre'));
        $this->assertThrows(fn () => $this->weigh('72'), $refused);
        $this->actingAs($this->staff)->get($url)->assertForbidden();
        $this->designate($this->staff);
        $this->get($url)->assertOk()->assertSee('Ngo');
        $this->weigh('72');
        $this->assertThrows(fn () => $this->weigh('72', user: $this->manager), $refused);

        app(DesignationService::class)->remove($this->president, $this->event, $this->event->designations()->sole()->id);
        $this->assertThrows(fn () => $this->weigh('72', user: $this->staff->fresh()), $refused);

        // Retirer le rôle retire aussi les désignations.
        $this->designate($this->staff);
        app(AccountService::class)->updateRoles($this->agent, $this->staff, ['buyer']);
        $this->assertSame(0, $this->event->designations()->count());
    }

    private function accept(?int $fee = 10000): void
    {
        app(CategoryChangeService::class)->configure($this->president, $this->event, ['accepted' => $fee !== null, 'fee' => $fee]);
    }

    private function pay(WeighIn $weighIn, bool $succeeded = true): void
    {
        $payment = app(CategoryChangeService::class)->pay($this->manager, $weighIn->fresh(), ['operator' => 'mtn', 'phone' => '670000000']);
        app(PaymentService::class)->handleCallback(app(SimulatedGateway::class)->callback($payment, $succeeded));
    }

    private function assertEntry(int $limit, EntryStatus $status): void
    {
        $this->entry->refresh();
        $this->assertSame([$this->category($limit), $status], [$this->entry->event_category_id, $this->entry->status]);
    }

    public function test_the_weight_must_be_inside_the_category(): void
    {
        $this->designate($this->staff);
        // La catégorie −66 kg existe à la fédération, même si cette compétition ne l'ouvre pas.
        foreach (['66,01', '70', '73,00'] as $weight) {
            $this->assertSame(WeighInDecision::Compliant, $this->weigh($weight)->decision);
        }
        foreach (['66', '60', '73,01', '95'] as $weight) {
            $this->assertInvalid('decision', fn () => $this->weigh($weight));
            // Sans l'accord du président, il ne reste que le refus.
            $this->assertInvalid('decision', fn () => $this->weigh($weight, ['change' => true]));
        }
        $this->assertSame(WeighInDecision::Refused, $this->weigh('60', ['refuse' => true])->decision);
        $this->assertEntry(73, EntryStatus::Disqualified);
        $this->weigh('72');
        $this->assertEntry(73, EntryStatus::Validated);
        $this->assertStringNotContainsString('66.01', AuditLog::where('action', 'like', 'pesee.%')->get()->toJson());
        $this->actingAs($this->agent)->get('/journal')->assertOk()->assertSee('Pesée : refusé, hors catégorie');
    }

    public function test_only_the_president_accepts_category_changes(): void
    {
        $service = app(CategoryChangeService::class);
        $this->assertThrows(fn () => $service->configure($this->agent, $this->event, ['accepted' => true, 'fee' => 5000]), AuthorizationException::class);
        foreach (['', 0, 'abc', 5000000] as $fee) {
            $this->assertInvalid('fee', fn () => $service->configure($this->president, $this->event, ['accepted' => true, 'fee' => $fee]));
        }
        $this->accept();
        $this->assertSame(10000, $this->event->refresh()->category_change_fee);
        $this->accept(null);
        $this->assertNull($this->event->refresh()->category_change_fee);
        // L'agent qui modifie l'événement ne touche pas à ce réglage.
        app(EventService::class)->update($this->agent, $this->event, ['category_change_fee' => 1, 'description' => 'x']);
        $this->assertNull($this->event->refresh()->category_change_fee);
    }

    public function test_a_heavier_athlete_moves_up_once_the_club_has_paid(): void
    {
        $this->designate($this->staff);
        $this->accept();
        $weighIn = $this->weigh('76', ['change' => true]);
        $this->assertSame([WeighInDecision::MovedUp, 10000, $this->category(81)], [$weighIn->decision, $weighIn->fee_amount, $weighIn->event_category_id]);
        $this->assertEntry(73, EntryStatus::AwaitingPayment);
        $this->accept(20000);
        $this->pay($weighIn, succeeded: false);
        $this->assertEntry(73, EntryStatus::AwaitingPayment);
        $this->pay($weighIn);
        $this->assertEntry(81, EntryStatus::Validated);
        $this->assertSame(10000, Payment::where('status', 'confirmed')->sole()->amount);
        $this->assertInvalid('payment', fn () => $this->pay($weighIn));

        // Les frais ne se paient qu'une fois ; un poids conforme ramène à la catégorie choisie.
        $this->accept(null);
        $this->assertNull($this->weigh('95', ['change' => true])->fee_amount);
        $this->assertEntry(100, EntryStatus::Validated);
        $this->assertSame(WeighInDecision::Compliant, $this->weigh('72')->decision);
        $this->assertEntry(73, EntryStatus::Validated);
    }

    public function test_a_lighter_athlete_moves_down_only_into_an_open_category(): void
    {
        $this->designate($this->staff);
        $this->accept();
        $this->assertInvalid('decision', fn () => $this->weigh('65', ['change' => true]));
        $heavy = Athlete::factory()->create(['club_id' => $this->club->id, 'sex' => 'M']);
        $this->entry = tap((new Entry)->forceFill([
            'event_id' => $this->event->id, 'event_category_id' => $this->category(81), 'entered_category_id' => $this->category(81), 'club_id' => $this->club->id,
            'athlete_id' => $heavy->id, 'function' => 'athlete', 'status' => EntryStatus::Validated, 'video_consented_at' => now(),
        ]))->save();
        $weighIn = $this->weigh('73', ['change' => true]);
        $this->assertSame(WeighInDecision::MovedDown, $weighIn->decision);
        $this->pay($weighIn);
        $this->assertEntry(73, EntryStatus::Validated);
    }

    public function test_a_payment_made_useless_by_a_correction_is_reported(): void
    {
        $this->designate($this->staff);
        $this->accept();
        $weighIn = $this->weigh('76', ['change' => true]);
        $payment = app(CategoryChangeService::class)->pay($this->manager, $weighIn, ['operator' => 'mtn', 'phone' => '670000000']);
        $this->weigh('72');
        app(PaymentService::class)->handleCallback(app(SimulatedGateway::class)->callback($payment, true));
        $this->assertEntry(73, EntryStatus::Validated);
        $this->assertDatabaseHas('audit_logs', ['action' => 'pesee.paiement_a_rembourser']);
        $this->assertContains('Frais à rembourser', $this->agent->notifications->pluck('data.title'));
    }

    public function test_a_category_waiting_for_a_payment_stays_open(): void
    {
        $this->designate($this->staff);
        $this->accept();
        $this->weigh('76', ['change' => true]);
        $kept = WeightCategory::where('sex', 'M')->where('limit_kg', 73)->pluck('id')->all();
        $this->assertInvalid('categories', fn () => app(EventService::class)->update($this->agent, $this->event, ['categories' => $kept]));
    }

    public function test_the_weight_and_the_moment_are_checked(): void
    {
        $this->designate($this->staff);
        foreach (['', 'abc', '5', '72,123', '1e2'] as $weight) {
            $this->assertInvalid('weight', fn () => $this->weigh($weight));
        }
        $this->entry->forceFill(['status' => EntryStatus::Pending])->save();
        $this->assertInvalid('weight', fn () => $this->weigh('72'));
        $this->entry->forceFill(['status' => EntryStatus::Validated])->save();
        $this->travelTo('2027-03-05 12:00');
        $this->assertInvalid('weight', fn () => $this->weigh('72'));
        $this->travelTo('2027-03-16 12:00');
        $this->assertInvalid('weight', fn () => $this->weigh('72'));
    }

    public function test_the_whole_path_on_the_web(): void
    {
        $show = "/evenements/{$this->event->id}";
        $this->actingAs($this->agent)->get("$show/designations")->assertOk()->assertSee('Seul le président')->assertDontSee('Fonction (facultatif)');
        Livewire::test(EventStaff::class, ['event' => $this->event])->set('user_id', $this->staff->id)->call('add')->assertForbidden();
        Livewire::actingAs($this->president)->test(EventStaff::class, ['event' => $this->event])->assertSee('Pesage')
            ->call('add')->assertHasErrors('user_id')->set('user_id', $this->staff->id)->set('position', 'Table centrale')->call('add')->assertHasNoErrors()->assertSee('Table centrale');
        $this->actingAs($this->agent)->get($show)->assertSee('Désignations (1)')->assertSee('Pesée');

        $this->actingAs($this->staff->fresh())->get('/tableau-de-bord')->assertSee('Mes désignations');
        $this->get('/evenements')->assertForbidden();
        Livewire::test(WeighIns::class, ['event' => $this->event])->set('search', $this->entry->athlete->last_name)->assertViewHas('suggestions', fn ($rows) => $rows->pluck('label')->contains($this->entry->person_name));
        Livewire::test(WeighIns::class, ['event' => $this->event])->call('select', $this->entry->id)->assertSee('plus de 66 à 73 kg')
            ->set('weight', '76')->call('record')->assertHasErrors('decision')->assertSee('n’accepte ni surclassement', false)->assertDontSee('Passer en');

        $this->actingAs($this->agent)->get($show)->assertSee('Non accepté')->assertDontSee('Enregistrer la décision');
        Livewire::test(EventShow::class, ['event' => $this->event])->set('change_accepted', true)->set('change_fee', '10000')->call('saveCategoryChange')->assertForbidden();
        Livewire::actingAs($this->president)->test(EventShow::class, ['event' => $this->event])->set('change_accepted', true)
            ->call('saveCategoryChange')->assertHasErrors('fee')->set('change_fee', '10000')->call('saveCategoryChange')->assertHasNoErrors()->assertSee('Accepté · 10 000 FCFA');

        Livewire::actingAs($this->staff->fresh())->test(WeighIns::class, ['event' => $this->event])->call('select', $this->entry->id)
            ->set('weight', '76')->call('record')->assertSee('Passer en Seniors · H −81 kg · 10 000 FCFA')->call('change')->assertHasNoErrors()->assertSee('Supplément à payer');
        Livewire::actingAs($this->manager)->test(EventShow::class, ['event' => $this->event])->assertSee('Surclassement en Seniors · H −81 kg')->assertDontSee('76,00')->assertDontSee('76 kg')
            ->call('askPayment', $this->entry->id)->set('phone', '12')->call('pay')->assertHasErrors('phone')
            ->set('phone', '670000000')->call('pay')->assertHasNoErrors()->call('simulate', true)->assertHasNoErrors()->assertSee('Reçu des frais');
        $this->assertEntry(81, EntryStatus::Validated);
        $this->get('/paiements?q=Ngo&paiement='.Payment::sole()->id)->assertOk()->assertSee('Surclassement Seniors · H −81 kg')->assertSee('Voir le dossier');
        $this->get(Payment::sole()->receipt_url)->assertOk()->assertSee('10 000 FCFA');
        $this->get('/calendrier/'.$this->event->id)->assertSee('Accepté · 10 000 FCFA');
        $this->get('/tableau-de-bord')->assertOk();
    }

    public function test_the_api(): void
    {
        $this->designate($this->staff);
        $url = "/api/v1/events/{$this->event->id}/weigh-ins";
        $body = ['entry_id' => $this->entry->id, 'weight' => 76];
        $this->postJson($url, $body)->assertUnauthorized();
        $this->withToken($this->staff->createToken('t')->plainTextToken);
        $this->postJson($url, $body)->assertJsonValidationErrorFor('decision');
        $this->postJson($url, [...$body, 'change' => true])->assertJsonValidationErrorFor('decision');
        $this->accept();
        $this->postJson($url, [...$body, 'change' => true])->assertCreated()->assertJsonPath('data.decision', 'moved_up')->assertJsonPath('data.entry.status', 'awaiting_payment');
        $this->putJson("/api/v1/events/{$this->event->id}/category-change", ['accepted' => false])->assertForbidden();
        $this->postJson("/api/v1/entries/{$this->entry->id}/payment", ['operator' => 'mtn', 'phone' => '670000000'])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withToken($this->manager->createToken('t')->plainTextToken)->postJson($url, $body)->assertForbidden();
        $this->postJson("/api/v1/entries/{$this->entry->id}/payment", ['operator' => 'mtn', 'phone' => '670000000'])->assertStatus(202)->assertJsonPath('data.amount', 10000);
    }

    public function test_the_public_search_finds_athletes_clubs_and_events(): void
    {
        $this->event('Coupe secrète', publish: false);
        Club::factory()->create(['name' => 'Club Bonanjo fermé', 'active' => false]);
        $this->get('/recherche')->assertOk()->assertSee('Tapez au moins deux lettres');
        Livewire::test(Search::class)->set('search', 'ngo')->assertSee('Ngo')->assertDontSee('Championnat national')
            ->set('search', 'bonanjo')->assertSee('Club Bonanjo')->assertDontSee('fermé')
            ->set('search', 'national yaoundé')->assertSee('Championnat national')
            ->set('search', 'secrète')->assertSee('Aucun résultat');
        $other = Athlete::factory()->create(['last_name' => 'Ailleurs']);
        $this->get('/judokas?club='.$this->club->id)->assertSee('Ngo')->assertDontSee($other->last_name);
        $this->getJson('/api/v1/events?q=national')->assertJsonCount(1, 'data');
    }
}
