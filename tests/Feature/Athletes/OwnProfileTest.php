<?php

namespace Tests\Feature\Athletes;

use App\Enums\AccountStatus;
use App\Enums\Role;
use App\Livewire\Athletes\Athletes;
use App\Livewire\Athletes\MyProfile;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class OwnProfileTest extends TestCase
{
    use RefreshDatabase;

    private Athlete $athlete;

    private User $user;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->seed(ReferenceDataSeeder::class);
        $this->athlete = Athlete::factory()->create(['last_name' => 'Ngo']);
        $this->user = User::factory()->role(Role::Athlete)->create(['email' => 'ngo@judo.test']);
        $this->agent = User::factory()->role(Role::FederationAgent)->create();
    }

    private function link(): void
    {
        $this->athlete->forceFill(['user_id' => $this->user->id])->save();
    }

    public function test_the_federation_links_and_unlinks_an_athlete_account(): void
    {
        $this->actingAs($this->user)->get('/ma-fiche')->assertForbidden();
        $this->get('/tableau-de-bord')->assertDontSee('Ma fiche');

        User::factory()->role(Role::Coach)->create(['email' => 'coach@judo.test']);
        $screen = Livewire::actingAs($this->agent)->test(Athletes::class)->call('select', $this->athlete->id);
        foreach (['inconnu@judo.test', 'coach@judo.test'] as $email) {
            $screen->set('account_email', $email)->call('linkAccount')->assertHasErrors('account_email');
        }
        $screen->set('account_email', ' NGO@judo.test ')->call('linkAccount')->assertHasNoErrors()->assertSee('Détacher le compte');
        $this->assertSame($this->user->id, $this->athlete->refresh()->user_id);
        $this->actingAs($this->user)->get('/tableau-de-bord')->assertSee('Ma fiche');
        $this->get('/ma-fiche')->assertOk()->assertSee('Ngo');

        $other = Athlete::factory()->create();
        Livewire::actingAs($this->agent)->test(Athletes::class)->call('select', $other->id)
            ->set('account_email', 'ngo@judo.test')->call('linkAccount')->assertHasErrors('account_email')
            ->call('select', $this->athlete->id)->call('linkAccount')->assertHasNoErrors();
        $this->assertNull($this->athlete->refresh()->user_id);
        $this->assertSame(2, AuditLog::where('action', 'athlete.compte')->count());
    }

    public function test_the_club_does_not_link_accounts(): void
    {
        $manager = User::factory()->role(Role::ClubManager, $this->athlete->club_id)->create();
        Livewire::actingAs($manager)->test(Athletes::class)->call('select', $this->athlete->id)->assertDontSee('Lier ce compte')
            ->set('account_email', 'ngo@judo.test')->call('linkAccount')->assertForbidden();
    }

    public function test_the_athlete_changes_the_photo_on_the_web(): void
    {
        $this->link();
        $screen = Livewire::actingAs($this->user)->test(MyProfile::class)->call('save')->assertHasErrors('photo')
            ->set('photo', UploadedFile::fake()->image('a.jpg'))->call('save')->assertHasNoErrors();
        $first = $this->athlete->refresh()->photo_path;
        Storage::disk('local')->assertExists($first);

        $screen->set('photo', UploadedFile::fake()->image('b.png'))->call('save')->assertHasNoErrors();
        Storage::disk('local')->assertMissing($first)->assertExists($this->athlete->refresh()->photo_path);
    }

    public function test_the_athlete_changes_only_the_photo_in_the_api(): void
    {
        $this->link();
        $this->withToken($this->user->createToken('t')->plainTextToken);
        $url = "/api/v1/athletes/{$this->athlete->id}";

        $this->patchJson($url, ['last_name' => 'Autre'])->assertForbidden();
        $this->getJson($url)->assertOk()->assertJsonPath('data.birth_date', '2000-05-10');
        $this->postJson("$url/photo")->assertJsonValidationErrorFor('photo');
        $this->post("$url/photo", ['photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->post("$url/photo", ['photo' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame('Ngo', $this->athlete->refresh()->last_name);
        $this->assertNotNull($this->athlete->photo_path);

        $other = Athlete::factory()->create();
        $this->post("/api/v1/athletes/{$other->id}/photo", ['photo' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->assertForbidden();
        $this->getJson("/api/v1/athletes/{$other->id}")->assertJsonMissingPath('data.birth_date');
    }

    public function test_the_right_ends_with_the_role_or_the_account(): void
    {
        $this->link();
        $this->user->forceFill(['status' => AccountStatus::Disabled])->save();
        $this->assertFalse($this->user->can('own-athlete'));
        $this->user->forceFill(['status' => AccountStatus::Active])->save();
        $this->assertTrue($this->user->can('own-athlete'));
        $this->user->roleAssignments()->delete();
        $this->assertFalse($this->user->fresh()->can('own-athlete'));
    }
}
