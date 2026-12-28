<?php

namespace Tests\Feature\Licences;

use App\Enums\LicenceStatus;
use App\Enums\Role;
use App\Livewire\Licences\LicenceForm;
use App\Livewire\Licences\Licences;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\Fee;
use App\Models\Licence;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LicenceWebAndApiTest extends TestCase
{
    use RefreshDatabase;

    private Club $club;

    private User $manager;

    private User $agent;

    private Athlete $athlete;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(ReferenceDataSeeder::class);
        Fee::where('type', 'athlete_licence')->update(['amount' => 5000, 'active' => true]);
        $this->club = Club::factory()->create();
        $this->manager = User::factory()->role(Role::ClubManager, $this->club->id)->create();
        $this->agent = User::factory()->role(Role::FederationAgent)->create();
        $this->athlete = Athlete::factory()->create(['club_id' => $this->club->id, 'last_name' => 'Ngo']);
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('t')->plainTextToken);
    }

    public function test_the_whole_path_on_the_web(): void
    {
        $this->actingAs($this->manager);
        $other = Athlete::factory()->create();
        Livewire::test(LicenceForm::class)->assertSee('Ngo')->assertDontSee($other->last_name)
            ->call('submit')->assertHasErrors('athlete_id')
            ->set('athlete_id', $this->athlete->id)->call('submit')->assertHasNoErrors()->assertRedirect();
        $licence = Licence::sole();
        Livewire::test(LicenceForm::class)->assertDontSee('Ngo');

        Livewire::test(Licences::class)->call('select', $licence->id)->assertSee('Payer 5 000 FCFA')
            ->call('pay')->assertHasErrors('phone')
            ->set('phone', '670123456')->call('pay')->assertHasNoErrors()->assertSet('phone', '')->assertSee('En attente de la réponse')
            ->call('simulate', false)->assertSee('Le dernier paiement a échoué')
            ->set('phone', '670123456')->call('pay')->call('simulate', true)
            ->assertSee('Reçu de paiement')->assertDontSee('Valider la licence')
            ->call('approve')->assertForbidden();

        $this->actingAs($this->agent);
        Livewire::test(Licences::class)->call('filter', 'paid')->assertSee('Ngo')->call('select', $licence->id)
            ->call('refuse')->assertHasErrors('reason')->set('reason', 'Photo absente')->call('refuse')->assertSee('Photo absente')
            ->call('resubmit')->call('approve')->assertHasNoErrors()->assertSee('CMR-');
        $this->assertSame(LicenceStatus::Validated, $licence->refresh()->status);
        $this->get('/athletes')->assertSee('Validée');
    }

    public function test_pages_and_rows_follow_the_club(): void
    {
        foreach (['/licences', '/licences/nouvelle'] as $url) {
            $this->get($url)->assertRedirect('/connexion');
        }
        $this->as($this->manager)->postJson('/api/v1/licences', ['function' => 'athlete', 'athlete_id' => $this->athlete->id])->assertCreated();
        $licence = Licence::sole();
        $stranger = User::factory()->role(Role::ClubManager, Club::factory()->create()->id)->create();
        $this->actingAs($stranger)->get('/licences?licence='.$licence->id)->assertOk()->assertDontSee('Ngo');
        Livewire::test(Licences::class)->set('selectedId', $licence->id)->call('pay')->assertNotFound();
        $this->actingAs(User::factory()->role(Role::Athlete)->create())->get('/licences')->assertForbidden();
        $this->actingAs(User::factory()->role(Role::Coach, $this->club->id)->create())->get('/licences')->assertForbidden();
    }

    public function test_the_whole_path_in_the_api(): void
    {
        $body = ['function' => 'athlete', 'athlete_id' => $this->athlete->id];
        $this->postJson('/api/v1/licences', $body)->assertUnauthorized();
        $id = $this->as($this->manager)->postJson('/api/v1/licences', $body)->assertCreated()->assertJsonPath('data.status', 'requested')->json('data.id');
        $this->postJson('/api/v1/licences', $body)->assertJsonValidationErrorFor('athlete_id');

        $pay = fn () => $this->withHeader('Idempotency-Key', 'k1')->postJson("/api/v1/licences/$id/payment", ['operator' => 'orange', 'phone' => '690123456']);
        $payment = $pay()->assertStatus(202)->assertJsonPath('data.status', 'pending')->json('data.id');
        $this->assertSame($payment, $pay()->json('data.id'));
        $this->patchJson("/api/v1/licences/$id", ['status' => 'validated'])->assertForbidden();

        Licence::sole()->forceFill(['status' => LicenceStatus::Paid])->save();
        $this->as($this->agent)->patchJson("/api/v1/licences/$id", ['status' => 'refused'])->assertJsonValidationErrorFor('reason');
        $this->patchJson("/api/v1/licences/$id", ['status' => 'validated'])->assertOk()->assertJsonPath('data.status', 'validated');
        $this->getJson('/api/v1/licences?status=validated&q=ngo')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/licences?status=paid')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/licences?status=x')->assertUnprocessable();
    }
}
