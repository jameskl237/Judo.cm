<?php

namespace Tests\Feature\Athletes;

use App\Enums\LicenceStatus;
use App\Enums\Role;
use App\Enums\TransferStatus;
use App\Livewire\Athletes\TransferForm;
use App\Livewire\Athletes\Transfers;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\Club;
use App\Models\Fee;
use App\Models\Licence;
use App\Models\Season;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Athletes\TransferService;
use App\Services\Federation\DashboardService;
use App\Services\Federation\LicenceService;
use App\Services\Payments\PaymentReport;
use App\Services\Payments\PaymentService;
use App\Services\Payments\SimulatedGateway;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class TransferTest extends TestCase
{
    use RefreshDatabase;

    private TransferService $transfers;

    private Club $from;

    private Club $to;

    private User $manager;

    private User $newManager;

    private User $agent;

    private Athlete $athlete;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(ReferenceDataSeeder::class);
        Fee::query()->update(['amount' => 5000, 'active' => true]);
        $this->transfers = app(TransferService::class);
        [$this->from, $this->to] = [Club::factory()->create(['name' => 'Club Z']), Club::factory()->create(['name' => 'Club B'])];
        $this->manager = User::factory()->role(Role::ClubManager, $this->from->id)->create();
        $this->newManager = User::factory()->role(Role::ClubManager, $this->to->id)->create();
        $this->agent = User::factory()->role(Role::FederationAgent)->create();
        $this->athlete = Athlete::factory()->create(['club_id' => $this->from->id, 'last_name' => 'Ngo']);
    }

    private function assertInvalid(string $key, callable $action): void
    {
        try {
            $action();
            $this->fail("Une erreur sur $key était attendue");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }

    private function request(): Transfer
    {
        return $this->transfers->request($this->manager, $this->athlete, $this->to->id);
    }

    private function accepted(): Transfer
    {
        return $this->transfers->accept($this->newManager, $this->request());
    }

    public function test_the_athlete_moves_only_after_the_new_club_then_the_federation(): void
    {
        $titles = fn (User $user): array => $user->notifications()->get()->pluck('data.title')->sort()->values()->all();
        $transfer = $this->request();
        $this->assertSame([TransferStatus::AwaitingClub, true], [$transfer->status, $transfer->requested_by_club]);
        $this->assertSame([[], [], ['Arrivée à accepter']], array_map($titles, [$this->agent, $this->manager, $this->newManager]));
        $this->assertInvalid('status', fn () => $this->transfers->approve($this->agent, $transfer));

        $transfer = $this->transfers->accept($this->newManager, $transfer);
        $this->assertSame([TransferStatus::Pending, $this->from->id], [$transfer->status, $this->athlete->refresh()->club_id]);
        $this->assertNotNull($transfer->club_accepted_at);
        $this->assertNull($transfer->decided_at);
        $this->assertSame(['Transfert à valider'], $titles($this->agent));
        $this->assertInvalid('status', fn () => $this->transfers->accept($this->newManager, $transfer));
        $this->assertInvalid('status', fn () => $this->transfers->refuse($this->newManager, $transfer, 'Trop tard'));

        $transfer = $this->transfers->approve($this->agent, $transfer);
        $this->assertSame([TransferStatus::Approved, $this->to->id], [$transfer->status, $this->athlete->refresh()->club_id]);
        $this->assertNotNull($transfer->refresh()->decided_at);
        $this->assertSame(['transfert.demande', 'transfert.accord_club', 'transfert.validation'], AuditLog::where('subject_id', $transfer->id)->orderBy('id')->pluck('action')->all());
        $this->assertInvalid('status', fn () => $this->transfers->refuse($this->agent, $transfer, 'Trop tard'));
        $this->assertSame([["Transfert accepté par le club d'arrivée", 'Transfert validé'], ['Arrivée à accepter', 'Transfert validé']], array_map($titles, [$this->manager, $this->newManager]));
        $this->actingAs($this->agent)->get('/journal')->assertOk()->assertSee('Transfert demandé')->assertSee("Transfert accepté par le club d'arrivée")->assertSee('Ngo');
    }

    public function test_the_refusal_of_the_new_club_cancels_everything(): void
    {
        $transfer = $this->request();
        $this->assertInvalid('reason', fn () => $this->transfers->refuse($this->newManager, $transfer, ' '));
        $transfer = $this->transfers->refuse($this->newManager, $transfer, 'Effectif complet');

        $this->assertSame([TransferStatus::Refused, true, $this->from->id], [$transfer->status, $transfer->refused_by_club, $this->athlete->refresh()->club_id]);
        $this->assertInvalid('status', fn () => $this->transfers->accept($this->newManager, $transfer));
        $this->assertInvalid('status', fn () => $this->transfers->approve($this->agent, $transfer));
        $this->assertSame([0, 1], [$this->agent->notifications()->count(), $this->manager->notifications()->count()]);
        $this->assertSame(TransferStatus::AwaitingClub, $this->request()->status);
    }

    public function test_the_refusal_of_the_federation_cancels_even_after_the_agreement_of_the_new_club(): void
    {
        $transfer = $this->transfers->refuse($this->agent, $this->accepted(), 'Dossier incomplet');
        $this->assertSame([TransferStatus::Refused, false, $this->from->id], [$transfer->status, $transfer->refused_by_club, $this->athlete->refresh()->club_id]);
    }

    public function test_the_federation_cannot_replace_the_agreement_of_the_new_club(): void
    {
        $transfer = $this->transfers->request($this->agent, $this->athlete, $this->to->id);
        $this->assertThrows(fn () => $this->transfers->accept($this->agent, $transfer), AuthorizationException::class);
        $this->transfers->refuse($this->newManager, $transfer, 'Non');
        $this->assertSame(["Transfert refusé par le club d'arrivée"], $this->agent->notifications()->get()->pluck('data.title')->all());
    }

    public function test_the_current_licence_follows_and_the_receipt_keeps_its_payer(): void
    {
        $service = app(LicenceService::class);
        $licence = $service->request($this->manager, ['function' => 'athlete', 'athlete_id' => $this->athlete->id]);
        $payment = $service->pay($this->manager, $licence, ['operator' => 'mtn', 'phone' => '670123456']);
        app(PaymentService::class)->handleCallback((new SimulatedGateway)->callback($payment, true));
        $past = Season::create(['name' => '2020-2021', 'starts_on' => '2020-09-01', 'ends_on' => '2021-08-31']);
        $old = (new Licence)->forceFill([...$licence->fresh()->only(['club_id', 'athlete_id', 'function', 'amount']), 'season_id' => $past->id, 'status' => LicenceStatus::Validated]);
        $old->save();

        $this->transfers->approve($this->agent, $this->accepted());

        $this->assertSame([$this->to->id, LicenceStatus::Paid], [$licence->refresh()->club_id, $licence->status]);
        $this->assertSame($this->from->id, $old->refresh()->club_id);
        $this->assertSame([0, 1], [$service->managedBy($this->manager)->whereKey($licence->id)->count(), $service->managedBy($this->newManager)->whereKey($licence->id)->count()]);
        $report = app(PaymentReport::class);
        $this->assertSame([1, 0, 1], array_map(fn (User $user) => $report->visibleTo($user)->count(), [$this->manager, $this->newManager, $this->agent]));
        $this->assertSame([5000, 0], array_map(fn (User $user) => app(DashboardService::class)->for($user)['revenue'], [$this->manager, $this->newManager]));
        $this->actingAs($this->manager)->get('/paiements')->assertOk()->assertSee('Club Z');
        $this->get($payment->refresh()->receipt_url)->assertOk()->assertSee('Club Z')->assertDontSee('Club B');
    }

    public function test_a_refusal_needs_a_reason_and_allows_a_new_request(): void
    {
        $transfer = $this->request();
        $this->assertInvalid('reason', fn () => $this->transfers->refuse($this->agent, $transfer, ' '));
        $this->assertInvalid('to_club_id', fn () => $this->request());
        $this->transfers->refuse($this->agent, $transfer, 'Dossier incomplet');
        $this->assertSame($this->from->id, $this->athlete->refresh()->club_id);
        $this->request();
        $this->assertDatabaseCount('transfers', 2);
    }

    public function test_the_target_must_be_another_active_club(): void
    {
        foreach ([$this->from->id, 'inconnu', null] as $id) {
            $this->assertInvalid('to_club_id', fn () => $this->transfers->request($this->manager, $this->athlete, $id));
        }
        $transfer = $this->accepted();
        $this->to->forceFill(['active' => false])->save();
        $this->assertInvalid('status', fn () => $this->transfers->approve($this->agent, $transfer));
        $this->assertSame([$this->from->id, TransferStatus::Pending], [$this->athlete->refresh()->club_id, $transfer->refresh()->status]);
    }

    public function test_rights(): void
    {
        $refused = AuthorizationException::class;
        // Le club d'arrivée ne peut pas prendre un athlète lui-même.
        $this->assertThrows(fn () => $this->transfers->request($this->newManager, $this->athlete, $this->to->id), $refused);
        $transfer = $this->request();
        $stranger = User::factory()->role(Role::ClubManager, Club::factory()->create()->id)->create();
        // Seul le club d'arrivée répond à la première étape, seule la fédération valide à la seconde.
        foreach ([$this->manager, $stranger] as $user) {
            $this->assertThrows(fn () => $this->transfers->accept($user, $transfer), $refused);
            $this->assertThrows(fn () => $this->transfers->refuse($user, $transfer, 'x'), $refused);
        }
        $this->assertThrows(fn () => $this->transfers->accept($this->agent, $transfer), $refused);
        $this->transfers->accept($this->newManager, $transfer);
        foreach ([$this->manager, $this->newManager, $stranger] as $user) {
            $this->assertThrows(fn () => $this->transfers->approve($user, $transfer), $refused);
        }
        $this->assertSame([1, 1, 1, 0], array_map(fn (User $user) => $this->transfers->visibleTo($user)->count(), [$this->manager, $this->newManager, $this->agent, $stranger]));

        $this->transfers->approve($this->agent, $transfer);
        $this->assertThrows(fn () => $this->transfers->request($this->manager, $this->athlete, $this->to->id), $refused);
        $this->assertFalse($this->transfers->request($this->agent, $this->athlete, $this->from->id)->requested_by_club);
    }

    public function test_the_whole_path_on_the_web(): void
    {
        $this->actingAs($this->newManager)->get("/athletes/{$this->athlete->id}/transferer")->assertForbidden();
        $this->actingAs($this->manager)->get('/athletes?athlete='.$this->athlete->id)->assertSee('Transférer vers un autre club');
        Livewire::test(TransferForm::class, ['athlete' => $this->athlete])->assertSee('Club B')
            ->call('submit')->assertHasErrors('to_club_id')->set('to_club_id', $this->to->id)->call('submit')->assertHasNoErrors()->assertRedirect();
        $transfer = Transfer::sole();
        $this->get('/athletes?athlete='.$this->athlete->id)->assertSee('Transfert en cours vers Club B')->assertSee('Transferts (1)');
        $this->get('/athletes/transferts?transfert='.$transfer->id)->assertOk()->assertSee('Ngo')->assertDontSee('Valider le transfert');
        Livewire::test(Transfers::class)->call('select', $transfer->id)->call('approve')->assertForbidden();

        $this->actingAs($this->newManager)->get('/tableau-de-bord')->assertSee('Transferts');
        $this->get('/athletes/transferts?transfert='.$transfer->id)->assertOk()->assertSee('Arrivée')->assertSee('Accepter cet athlète')->assertDontSee('Valider le transfert');
        $this->actingAs($this->agent)->get('/athletes/transferts?transfert='.$transfer->id)->assertSee('abord accepter')->assertDontSee('Valider le transfert');
        $this->actingAs($this->newManager);
        Livewire::test(Transfers::class)->call('select', $transfer->id)->call('accept')->assertHasNoErrors()->assertDontSee('Accepter cet athlète')->assertDontSee('Refuser et annuler');

        $this->actingAs($this->agent);
        Livewire::test(Transfers::class)->call('filter', 'pending')->call('select', $transfer->id)->assertSee('Il a fait la demande')
            ->call('refuse')->assertHasErrors('reason')->call('approve')->assertHasNoErrors()->assertDontSee('Valider le transfert');
        $this->assertSame($this->to->id, $this->athlete->refresh()->club_id);
    }

    public function test_the_whole_path_in_the_api(): void
    {
        $body = ['athlete_id' => $this->athlete->id, 'to_club_id' => $this->to->id];
        $this->postJson('/api/v1/transfers', $body)->assertUnauthorized();
        $this->withToken($this->manager->createToken('t')->plainTextToken);
        $id = $this->postJson('/api/v1/transfers', $body)->assertCreated()->assertJsonPath('data.to_club.name', 'Club B')->json('data.id');
        $this->patchJson("/api/v1/transfers/$id", ['status' => 'approved'])->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withToken($this->newManager->createToken('t')->plainTextToken);
        $this->patchJson("/api/v1/transfers/$id", ['status' => 'accepted'])->assertOk()->assertJsonPath('data.status', 'pending');

        $this->app['auth']->forgetGuards();
        $this->withToken($this->agent->createToken('t')->plainTextToken);
        $this->patchJson("/api/v1/transfers/$id", ['status' => 'refused'])->assertJsonValidationErrorFor('reason');
        $this->patchJson("/api/v1/transfers/$id", ['status' => 'approved'])->assertOk()->assertJsonPath('data.status', 'approved');
        $this->getJson('/api/v1/transfers?status=approved')->assertJsonCount(1, 'data');
    }
}
