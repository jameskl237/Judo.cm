<?php

namespace Tests\Feature\Licences;

use App\Enums\LicenceStatus;
use App\Enums\Role;
use App\Livewire\Licences\VerifyLicence;
use App\Models\Athlete;
use App\Models\Fee;
use App\Models\Licence;
use App\Models\User;
use App\Services\Federation\LicenceCard;
use App\Services\Federation\LicenceService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LicenceCardTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-28');
        $this->seed(ReferenceDataSeeder::class);
        Fee::query()->update(['amount' => 0, 'active' => true]);
        $this->agent = User::factory()->role(Role::FederationAgent)->create();
    }

    private function licence(bool $approved = true, array $athlete = []): Licence
    {
        $service = app(LicenceService::class);
        $licence = $service->request($this->agent, ['function' => 'athlete', 'athlete_id' => Athlete::factory()->create(['last_name' => 'Ngo', ...$athlete])->id]);

        return $approved ? $service->approve($this->agent, $licence) : $licence;
    }

    private function url(Licence $licence): string
    {
        return app(LicenceCard::class)->verificationUrl($licence);
    }

    public function test_the_card_shows_a_qr_code_behind_a_temporary_link(): void
    {
        $licence = $this->licence();
        $this->get($licence->card_url)->assertOk()->assertSee('CMR-26-00001')->assertSee('<svg', false)->assertDontSee('<?xml', false);
        $this->get("/licences/{$licence->id}/carte")->assertForbidden();
        $this->assertNull($this->licence(approved: false)->card_url);
    }

    public function test_the_card_follows_the_plastic_card_of_the_federation(): void
    {
        $licence = $this->licence(athlete: ['last_name' => 'Ngo Bell', 'first_name' => 'Jean', 'birth_date' => '2000-03-22', 'sex' => 'M']);
        $licence->club->forceFill(['name' => 'Energy Judo Club', 'acronym' => 'EJC'])->save();
        // La carte reste en français et en anglais, quelle que soit la langue de la page.
        app()->setLocale('ja');
        $this->get($licence->fresh()->card_url)->assertOk()
            ->assertSee('Fédération Camerounaise de Judo')->assertSee('EJC')->assertSee('Energy Judo Club')->assertSee('Licence sportive 2026-2027')
            ->assertSee('NGO BELL JEAN')->assertSee('ATHLÈTE SENIOR')->assertSee('22.03.2000')->assertSee('31.08.2027')
            ->assertSee('NGO > BELL > Jean')->assertSee('The use of this card');
    }

    public function test_the_card_of_a_referee_has_no_athlete_details(): void
    {
        $referee = User::factory()->role(Role::Referee)->create(['last_name' => 'Mbarga']);
        $licence = $this->licence();
        $licence->forceFill(['athlete_id' => null, 'user_id' => $referee->id, 'function' => 'referee'])->save();
        $this->get($licence->fresh()->card_url)->assertOk()->assertSee('MBARGA')->assertSee('ARBITRE')->assertDontSee('Date of birth');
    }

    public function test_scanning_confirms_a_valid_licence_without_personal_data(): void
    {
        $licence = $this->licence(athlete: ['birth_date' => '2012-03-04', 'guardian_name' => 'Parent Secret', 'photo_path' => 'athletes/x.jpg']);
        $this->get($this->url($licence))->assertOk()->assertSee('Licence valide')->assertSee('Ngo')
            ->assertDontSee('Parent Secret')->assertDontSee('2012')->assertDontSee('x.jpg');
        // La signature ne dépend pas du nom de domaine.
        $this->get(str_replace(url('/'), 'http://judo.local', $this->url($licence)))->assertOk();
    }

    public function test_a_forged_or_borrowed_signature_is_rejected(): void
    {
        [$first, $second] = [$this->licence(), $this->licence(athlete: ['last_name' => 'Autre'])];
        $urls = ["/licences/verifier/{$first->id}", $this->url($first).'0', str_replace($first->id, $second->id, $this->url($first)), '/licences/verifier/inconnu'];
        foreach ($urls as $url) {
            $this->get($url)->assertNotFound()->assertSee('Licence non reconnue')->assertDontSee('Ngo')->assertDontSee('Autre');
        }
        $this->get($this->url($this->licence(approved: false, athlete: ['last_name' => 'Attente'])))->assertNotFound();
    }

    public function test_an_old_qr_code_shows_that_the_licence_expired(): void
    {
        $licence = $this->licence();
        $url = $this->url($licence);
        $this->travelTo('2027-09-01');
        $this->get($url)->assertOk()->assertSee('Licence expirée')->assertDontSee('Licence valide');
    }

    public function test_manual_check_by_number_for_staff_only(): void
    {
        $this->licence();
        $this->get('/licences/verifier')->assertRedirect('/connexion');
        $this->actingAs(User::factory()->role(Role::Athlete)->create())->get('/licences/verifier')->assertForbidden();
        $this->actingAs(User::factory()->role(Role::TechnicalStaff)->create())->get('/licences/verifier')->assertOk()->assertSee('Vérifier une licence');
        Livewire::test(VerifyLicence::class)->call('check')->assertHasErrors('number')
            ->set('number', ' cmr-26-00001 ')->call('check')->assertSee('Licence valide')
            ->set('number', 'CMR-26-99999')->call('check')->assertSee('Licence non reconnue')->assertDontSee('Ngo');
    }

    public function test_the_api_gives_the_qr_content_once_validated(): void
    {
        $licence = $this->licence();
        $waiting = $this->licence(approved: false, athlete: ['last_name' => 'Attente']);
        $this->withToken($this->agent->createToken('t')->plainTextToken);
        $url = $this->getJson('/api/v1/licences?q=ngo')->json('data.0.verification_url');
        $this->assertSame($this->url($licence), $url);
        $this->getJson('/api/v1/licences?q=attente')->assertJsonPath('data.0.id', $waiting->id)->assertJsonPath('data.0.verification_url', null)->assertJsonPath('data.0.card_url', null);
        $this->assertSame(LicenceStatus::Validated, $licence->status);
    }
}
