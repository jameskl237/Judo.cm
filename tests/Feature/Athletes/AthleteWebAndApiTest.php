<?php

namespace Tests\Feature\Athletes;

use App\Enums\Role;
use App\Livewire\Athletes\AthleteForm;
use App\Livewire\Athletes\Athletes;
use App\Livewire\Athletes\PublicSearch;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\Grade;
use App\Models\User;
use App\Models\WeightCategory;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AthleteWebAndApiTest extends TestCase
{
    use RefreshDatabase;

    private Club $club;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->seed(ReferenceDataSeeder::class);
        $this->club = Club::factory()->create(['name' => 'Club A']);
        $this->manager = User::factory()->role(Role::ClubManager, $this->club->id)->create();
    }

    private function minor(): Athlete
    {
        return Athlete::factory()->create([
            'club_id' => $this->club->id, 'last_name' => 'Jeune', 'birth_date' => today()->subYears(12), 'photo_path' => 'athletes/x.jpg',
            'guardian_name' => 'Parent Secret', 'guardian_consented_at' => now(),
        ]);
    }

    public function test_pages_follow_the_club_scope(): void
    {
        $own = Athlete::factory()->create(['club_id' => $this->club->id]);
        $other = Athlete::factory()->create();

        $this->get('/athletes')->assertRedirect('/connexion');
        $this->actingAs($this->manager)->get('/athletes')->assertOk()->assertSee($own->last_name)->assertDontSee($other->last_name);
        $this->get('/athletes?athlete='.$other->id)->assertOk()->assertDontSee($other->last_name);
        $this->get('/athletes/nouveau')->assertOk();
        $this->get("/athletes/{$own->id}/modifier")->assertOk();
        $this->get("/athletes/{$other->id}/modifier")->assertForbidden();

        $this->actingAs(User::factory()->role(Role::FederationAgent)->create())->get('/athletes')->assertSee($own->last_name)->assertSee($other->last_name);
        $this->actingAs(User::factory()->role(Role::Athlete)->create())->get('/athletes')->assertForbidden();
    }

    public function test_the_form_creates_then_edits(): void
    {
        $this->actingAs($this->manager);
        Livewire::test(AthleteForm::class)->assertSet('club_id', $this->club->id)
            ->call('submit')->assertHasErrors(['last_name', 'birth_date', 'sex'])
            ->set(['last_name' => 'Ngo', 'first_name' => 'Ada', 'birth_date' => '2000-05-10', 'sex' => 'F'])->assertSee('−57 kg')->assertDontSee('−73 kg')
            ->assertDontSee('Cet athlète est mineur')
            ->set(['grade_id' => Grade::first()->id, 'weight_category_id' => WeightCategory::firstWhere(['sex' => 'F', 'limit_kg' => 57])->id])
            ->call('submit')->assertHasErrors('consent')
            ->set(['consent' => true, 'photo' => UploadedFile::fake()->image('p.jpg')])->call('submit')->assertHasNoErrors()->assertRedirect();

        $athlete = Athlete::sole();
        Livewire::test(AthleteForm::class, ['athlete' => $athlete])->set('first_name', 'Eva')->call('submit')->assertHasNoErrors();
        $this->assertSame('Eva', $athlete->refresh()->first_name);
        Livewire::test(AthleteForm::class)->set('birth_date', today()->subYears(12)->toDateString())->assertSee('Cet athlète est mineur');
        Livewire::test(AthleteForm::class)->set(['club_id' => Club::factory()->create()->id])->call('submit')->assertForbidden();
        Livewire::test(Athletes::class)->set('search', 'zzz')->assertDontSee('Eva')->set('search', 'eva')->assertSee('Eva');
    }

    public function test_the_public_profile_hides_personal_data(): void
    {
        $athlete = $this->minor();

        foreach (['/judokas', "/judokas/{$athlete->id}", '/api/v1/athletes', "/api/v1/athletes/{$athlete->id}"] as $url) {
            $response = $this->get($url)->assertOk()->assertSee('Jeune')->assertSee('Club A');
            foreach (['Parent Secret', $athlete->birth_date->toDateString(), $athlete->birth_date->format('d/m/Y'), 'x.jpg'] as $secret) {
                $response->assertDontSee($secret);
            }
        }
        Livewire::test(PublicSearch::class)->set('search', 'inconnu')->assertDontSee('Jeune');
        $this->get('/judokas/inconnu')->assertNotFound();
    }

    public function test_an_adult_photo_is_served_by_a_signed_link_only(): void
    {
        $athlete = Athlete::factory()->create(['photo_path' => 'athletes/y.jpg']);
        $url = $this->getJson("/api/v1/athletes/{$athlete->id}")->json('data.photo_url');
        $this->assertStringContainsString('y.jpg', $url);
        $this->assertStringContainsString('expiration', $url);
    }

    public function test_api_returns_personal_data_to_the_club_only(): void
    {
        $athlete = $this->minor();
        $this->withToken($this->manager->createToken('t')->plainTextToken)->getJson("/api/v1/athletes/{$athlete->id}")
            ->assertJsonPath('data.guardian_name', 'Parent Secret')->assertJsonPath('data.birth_date', $athlete->birth_date->toDateString());

        $this->app['auth']->forgetGuards();
        $stranger = User::factory()->role(Role::ClubManager, Club::factory()->create()->id)->create();
        $this->withToken($stranger->createToken('t')->plainTextToken)->getJson("/api/v1/athletes/{$athlete->id}")->assertJsonMissingPath('data.guardian_name');
        $this->patchJson("/api/v1/athletes/{$athlete->id}", ['first_name' => 'X'])->assertForbidden();
    }

    public function test_api_creates_and_edits_but_never_moves_an_athlete(): void
    {
        $body = [
            'club_id' => $this->club->id, 'last_name' => 'Ngo', 'first_name' => 'Ada', 'birth_date' => '2000-05-10', 'sex' => 'F',
            'grade_id' => Grade::first()->id, 'weight_category_id' => WeightCategory::firstWhere(['sex' => 'F', 'limit_kg' => 57])->id, 'consent' => true,
        ];
        $this->postJson('/api/v1/athletes', $body)->assertUnauthorized();
        $this->withToken($this->manager->createToken('t')->plainTextToken);
        $id = $this->postJson('/api/v1/athletes', $body)->assertCreated()->assertJsonPath('data.weight_category.label', '−57 kg')->json('data.id');
        $this->patchJson("/api/v1/athletes/$id", ['first_name' => 'Eva'])->assertOk()->assertJsonPath('data.first_name', 'Eva')->assertJsonPath('data.last_name', 'Ngo');
        $this->patchJson("/api/v1/athletes/$id", ['club_id' => Club::factory()->create()->id])->assertJsonValidationErrorFor('club_id');
        $this->postJson('/api/v1/athletes', [...$body, 'birth_date' => ['x']])->assertUnprocessable();
    }

    public function test_the_list_filters_without_one_query_per_athlete(): void
    {
        Athlete::factory(10)->create(['club_id' => $this->club->id]);
        DB::enableQueryLog();
        $this->getJson('/api/v1/athletes?region=LIT&club='.$this->club->id)->assertOk()->assertJsonCount(10, 'data');
        $this->assertLessThan(10, count(DB::getQueryLog()));
        $this->getJson('/api/v1/athletes?region=SUD')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/athletes?per_page=500')->assertUnprocessable();
    }
}
