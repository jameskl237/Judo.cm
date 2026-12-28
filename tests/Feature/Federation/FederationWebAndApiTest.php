<?php

namespace Tests\Feature\Federation;

use App\Enums\Role;
use App\Livewire\Federation\ClubForm;
use App\Livewire\Federation\Clubs;
use App\Livewire\Federation\Settings;
use App\Models\Club;
use App\Models\Region;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class FederationWebAndApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
        Storage::fake('public');
        $this->seed(ReferenceDataSeeder::class);
    }

    private function user(Role $role, ?string $scope = null): User
    {
        return User::factory()->role($role, $scope)->create();
    }

    public function test_pages_are_reserved_to_the_federation(): void
    {
        $club = Club::factory()->create();
        $urls = ['/clubs', '/clubs/nouveau', "/clubs/{$club->id}/modifier", '/parametres', '/parametres/categories-age', '/parametres/categories-poids', '/parametres/grades', '/parametres/regions'];

        $this->actingAs($this->user(Role::ClubManager, $club->id));
        foreach ($urls as $url) {
            $this->get($url)->assertForbidden();
        }
        foreach ([Role::FederationAgent, Role::Administrator] as $role) {
            $this->actingAs($this->user($role));
            foreach ($urls as $url) {
                $this->get($url)->assertOk();
            }
        }
        $this->get('/parametres/inconnu')->assertNotFound();
    }

    public function test_club_form_creates_then_edits(): void
    {
        $this->actingAs($this->user(Role::FederationAgent));
        $region = Region::firstWhere('code', 'SUD')->id;
        Livewire::test(ClubForm::class)->set(['name' => 'Club Z', 'city' => 'Kribi'])->call('submit')->assertHasErrors('region_id')
            ->set(['region_id' => $region, 'manager.email' => 'z@example.com'])->call('submit')->assertHasErrors('manager.last_name')
            ->set(['manager.last_name' => 'Z', 'manager.first_name' => 'Ada', 'logo' => UploadedFile::fake()->image('l.png')])
            ->call('submit')->assertHasNoErrors()->assertRedirect();

        $club = Club::sole();
        $this->assertNotNull($club->logo_path);
        Livewire::test(ClubForm::class, ['club' => $club])->assertSet('city', 'Kribi')->set('tatami_count', '2')->call('submit')->assertHasNoErrors();
        $this->assertSame(2, $club->refresh()->tatami_count);
        $this->assertSame('z@example.com', $club->manager->email);
    }

    public function test_club_list_filters_and_disables(): void
    {
        $this->actingAs($this->user(Role::FederationAgent));
        $a = Club::factory()->create(['name' => 'Dojo Alpha']);
        Club::factory()->create(['name' => 'Dojo Beta']);

        Livewire::test(Clubs::class)->set('search', 'alpha')->assertSee('Dojo Alpha')->assertDontSee('Dojo Beta')
            ->set('search', '')->call('select', $a->id)->call('setActive', false)
            ->set('status', 'desactive')->assertDontSee('Dojo Beta');
        $this->assertFalse($a->refresh()->active);
    }

    public function test_settings_screen_saves_for_an_administrator_only(): void
    {
        $this->actingAs($this->user(Role::Administrator));
        Livewire::test(Settings::class)->set('fees.athlete_licence.amount', '')->call('saveFees')->assertHasErrors('fees.athlete_licence.amount')
            ->set('fees.athlete_licence.amount', '5000')->call('saveFees')->assertHasNoErrors()
            ->call('prepareNextSeason')->assertHasNoErrors()->assertSet('fees.athlete_licence.amount', 5000);
        Livewire::test(Settings::class, ['section' => 'categories-poids'])->call('addRow')->call('saveRows')->assertHasErrors('rows.14.limit_kg')
            ->call('removeRow', 14)->call('saveRows')->assertHasNoErrors();
        Livewire::test(Settings::class, ['section' => 'grades'])->call('addRow')->set(['rows.14.name' => '9e dan', 'rows.14.belt' => 'Rouge'])
            ->call('saveRows')->assertHasNoErrors()->assertCount('rows', 15);

        $this->actingAs($this->user(Role::FederationAgent));
        Livewire::test(Settings::class)->assertSee('Consultation seule')->call('saveFees')->assertForbidden();
    }

    public function test_public_api_hides_the_manager_and_disabled_clubs(): void
    {
        $club = Club::factory()->create(['name' => 'Visible']);
        $manager = $this->user(Role::ClubManager, $club->id);
        Club::factory()->create()->forceFill(['active' => false])->save();

        $this->getJson('/api/v1/clubs?region=LIT&q=visi')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonMissingPath('data.0.manager')->assertDontSee($manager->email);
        $this->getJson('/api/v1/clubs?per_page=1000')->assertUnprocessable();
        $this->withToken($this->user(Role::FederationAgent)->createToken('t')->plainTextToken)->getJson('/api/v1/clubs')
            ->assertJsonCount(2, 'data')->assertJsonFragment(['email' => $manager->email]);
    }

    public function test_api_writes_require_a_federal_account(): void
    {
        $body = ['name' => 'Club API', 'city' => 'Buea', 'region_id' => Region::firstWhere('code', 'SOU')->id];
        $this->postJson('/api/v1/clubs', $body)->assertUnauthorized();
        $this->withToken($this->user(Role::Athlete)->createToken('t')->plainTextToken)->postJson('/api/v1/clubs', $body)->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withToken($this->user(Role::FederationAgent)->createToken('t')->plainTextToken);
        $id = $this->postJson('/api/v1/clubs', $body)->assertCreated()->assertJsonPath('data.active', true)->json('data.id');
        $this->patchJson("/api/v1/clubs/$id", ['city' => 'Limbé', 'active' => false])->assertOk()
            ->assertJsonPath('data.city', 'Limbé')->assertJsonPath('data.name', 'Club API')->assertJsonPath('data.active', false);
        $this->patchJson("/api/v1/clubs/$id", ['name' => ''])->assertUnprocessable();
    }
}
