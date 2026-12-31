<?php

namespace Tests\Feature\Events;

use App\Enums\EntryStatus;
use App\Enums\EventStatus;
use App\Enums\Role;
use App\Livewire\Events\Accreditations;
use App\Livewire\Identity\MyAccount;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\Club;
use App\Models\Entry;
use App\Models\Event;
use App\Models\User;
use App\Services\Events\AccreditationService;
use App\Services\Events\Badge;
use App\Services\Events\DesignationService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Badges avec QR code (EVT-11). */
class AccreditationTest extends TestCase
{
    use RefreshDatabase;

    private AccreditationService $service;

    private User $president;

    private User $agent;

    private User $manager;

    private User $staff;

    private User $referee;

    private Club $club;

    private Event $event;

    private Entry $athlete;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->travelTo('2027-03-10 10:00');
        $this->seed(ReferenceDataSeeder::class);
        $this->service = app(AccreditationService::class);
        $this->club = Club::factory()->create(['name' => 'Club Bonanjo']);
        $this->president = User::factory()->role(Role::President)->create();
        $this->agent = User::factory()->role(Role::FederationAgent)->create();
        $this->manager = User::factory()->role(Role::ClubManager, $this->club->id)->create();
        $this->staff = User::factory()->role(Role::TechnicalStaff)->create(['last_name' => 'Pesage']);
        $this->referee = User::factory()->role(Role::Referee)->create(['last_name' => 'Sifflet']);
        $this->event = (new Event)->forceFill([
            'type' => 'competition', 'title' => 'Championnat national', 'region_id' => $this->club->region_id, 'city' => 'Yaoundé', 'starts_on' => '2027-03-14',
            'ends_on' => '2027-03-15', 'entry_deadline' => '2027-03-01', 'status' => EventStatus::Published, 'published_at' => now(),
        ]);
        $this->event->save();
        $this->athlete = $this->entry(['athlete_id' => Athlete::factory()->create(['club_id' => $this->club->id, 'last_name' => 'Ngo', 'photo_path' => 'athletes/ngo.jpg'])->id, 'function' => 'athlete']);
        foreach ([[$this->staff, 'technical_staff', 'Table centrale'], [$this->referee, 'referee', 'National']] as [$user, $role, $position]) {
            app(DesignationService::class)->designate($this->president, $this->event, ['user_id' => $user->id, 'role' => $role, 'position' => $position]);
        }
    }

    /** @param array<string, mixed> $person */
    private function entry(array $person, EntryStatus $status = EntryStatus::Validated): Entry
    {
        $entry = (new Entry)->forceFill([...$person, 'event_id' => $this->event->id, 'club_id' => $this->club->id, 'status' => $status, 'video_consented_at' => now()]);
        $entry->save();

        return $entry;
    }

    private function badge(string $name): Badge
    {
        return $this->service->badges($this->agent, $this->event)->first(fn (Badge $badge) => $badge->person->last_name === $name);
    }

    private function assertBadgeError(callable $action): void
    {
        try {
            $action();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('badges', $e->errors());

            return;
        }
        $this->fail('Une erreur était attendue');
    }

    public function test_only_validated_people_and_designated_staff_get_a_badge(): void
    {
        $coach = User::factory()->role(Role::Coach, $this->club->id)->create(['last_name' => 'Entraineur']);
        $this->entry(['user_id' => $coach->id, 'function' => 'coach']);
        // Proposé par son club et désigné : un seul badge.
        $this->entry(['user_id' => $this->referee->id, 'function' => 'referee']);
        foreach ([EntryStatus::Unpaid, EntryStatus::Pending, EntryStatus::Withdrawn, EntryStatus::Disqualified] as $status) {
            $this->entry(['athlete_id' => Athlete::factory()->create()->id, 'function' => 'athlete'], $status);
        }
        $this->assertSame(['Entraineur' => 'coach', 'Ngo' => 'athlete', 'Pesage' => 'official', 'Sifflet' => 'referee'],
            $this->service->badges($this->agent, $this->event)->mapWithKeys(fn (Badge $badge) => [$badge->person->last_name => $badge->kind->value])->all());
        $this->assertSame(['Fédération', 'Officiel · Table centrale'], [$this->badge('Pesage')->structure, $this->badge('Pesage')->role()]);
    }

    public function test_the_qr_code_shows_the_current_state(): void
    {
        $url = $this->service->verificationUrl($this->badge('Ngo')->key);
        $this->get($url)->assertOk()->assertSee('Badge valide')->assertSee('Ngo')->assertSee('Club Bonanjo')->assertSee('Championnat national');
        $this->get($url.'0')->assertNotFound()->assertSee('Badge non reconnu')->assertDontSee('Ngo');
        $this->get('/accreditations/verifier/e-'.$this->athlete->id)->assertNotFound();

        $this->athlete->forceFill(['status' => EntryStatus::Disqualified])->save();
        $this->get($url)->assertOk()->assertSee('Badge non valide')->assertSee('Engagement disqualifié');
        $this->athlete->forceFill(['status' => EntryStatus::Validated])->save();

        $staff = $this->service->verificationUrl($this->badge('Pesage')->key);
        $this->get($staff)->assertSee('Badge valide')->assertSee('Table centrale');
        $this->travelTo('2027-03-16 08:00');
        $this->get($url)->assertSee('Événement terminé');
        $this->travelTo('2027-03-10 10:00');
        app(DesignationService::class)->remove($this->president, $this->event, $this->event->designations()->where('user_id', $this->staff->id)->sole()->id);
        $this->get($staff)->assertNotFound()->assertSee('Badge non reconnu');
        $this->event->forceFill(['status' => EventStatus::Cancelled])->save();
        $this->get($url)->assertSee('Événement annulé');
    }

    public function test_the_photo_of_a_minor_stays_hidden_on_the_public_page(): void
    {
        $url = $this->service->verificationUrl($this->badge('Ngo')->key);
        $this->get($url)->assertSee('athletes/ngo.jpg');
        $this->athlete->athlete->forceFill(['birth_date' => '2012-01-01'])->save();
        $this->get($url)->assertOk()->assertSee('Badge valide')->assertDontSee('athletes/ngo.jpg');
    }

    public function test_badges_are_printed_four_per_sheet(): void
    {
        $url = "/evenements/{$this->event->id}/accreditations/impression";
        $keys = $this->service->badges($this->agent, $this->event)->pluck('key');
        $this->post($url, ['badges' => $keys->join(',')])->assertRedirect('/connexion');
        $this->actingAs($this->manager)->post($url, ['badges' => $keys->join(',')])->assertForbidden();
        $this->actingAs($this->agent)->post($url, ['badges' => $keys->join(',').',e-inconnu'])->assertOk()->assertSee('3 badges')->assertSee('Ngo')->assertSee('Pesage')->assertSee('<svg', false);
        $this->assertSame(3, AuditLog::where('action', 'accreditation.impression')->sole()->details['badges']);
        $this->assertBadgeError(fn () => $this->service->print($this->agent, $this->event, []));
        $this->event->forceFill(['status' => EventStatus::Draft])->save();
        $this->assertBadgeError(fn () => $this->service->print($this->agent, $this->event->refresh(), $keys->all()));
    }

    public function test_missing_photos_are_requested_once_a_day(): void
    {
        $this->entry(['athlete_id' => Athlete::factory()->create(['club_id' => $this->club->id, 'last_name' => 'Sansphoto'])->id, 'function' => 'athlete']);
        $this->assertSame(3, $this->service->remind($this->agent, $this->event));
        $this->assertStringContainsString('Sansphoto', $this->manager->notifications->sole()->data['body']);
        $this->assertContains('Ajoutez votre photo', $this->staff->notifications->pluck('data.title'));
        $this->assertBadgeError(fn () => $this->service->remind($this->agent, $this->event));
        $this->travel(25)->hours();
        $this->assertSame(3, $this->service->remind($this->agent, $this->event));
    }

    public function test_the_screen_and_the_photo_of_an_account(): void
    {
        $this->actingAs($this->agent)->get("/evenements/{$this->event->id}")->assertSee('Accréditations');
        Livewire::test(Accreditations::class, ['event' => $this->event])->set('search', $this->athlete->person_name)->assertViewHas('suggestions', fn ($rows) => $rows->pluck('label')->contains($this->athlete->person_name));
        Livewire::test(Accreditations::class, ['event' => $this->event])->assertSet('selected', ['e-'.$this->athlete->id])
            ->assertSee('1 avec photo · 2 sans photo')->assertSee('QR code de vérification du badge')->call('preview', $this->badge('Pesage')->key)->assertSee('preview-'.$this->badge('Pesage')->key)->call('filter', 'referee')->assertSee('Sifflet')->set('search', 'zzz')->assertSee('Aucun badge')->set('search', '')
            ->call('remind')->assertHasNoErrors()->assertSee('Relance envoyée pour 2 photos')->call('remind')->assertHasErrors('badges');

        // Livewire efface les fichiers temporaires de plus d'un jour : retour à la vraie date.
        $this->travelBack();
        Livewire::actingAs($this->referee)->test(MyAccount::class)->call('savePhoto')->assertHasErrors('photo')
            ->set('photo', UploadedFile::fake()->create('cv.pdf', 10))->call('savePhoto')->assertHasErrors('photo');
        Livewire::test(MyAccount::class)->set('photo', UploadedFile::fake()->image('moi.jpg'))->call('savePhoto')->assertHasNoErrors()->assertSee('Photo enregistrée');
        $first = $this->referee->refresh()->photo_path;
        Storage::disk('local')->assertExists($first);
        Livewire::test(MyAccount::class)->set('photo', UploadedFile::fake()->image('moi2.jpg'))->call('savePhoto')->assertHasNoErrors();
        Storage::disk('local')->assertMissing($first);
        Livewire::actingAs($this->agent)->test(Accreditations::class, ['event' => $this->event])->assertSee('2 avec photo · 1 sans photo');
        $this->get('/journal')->assertOk()->assertSee('Photos de badge demandées')->assertSee('Photo du compte modifiée');
    }
}
