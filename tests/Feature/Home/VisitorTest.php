<?php

namespace Tests\Feature\Home;

use App\Enums\Language;
use App\Enums\Role;
use App\Livewire\Home\UpcomingEvents;
use App\Models\Event;
use App\Models\Region;
use App\Models\User;
use App\Services\Events\EventService;
use App\Services\Identity\Navigation;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Parcours d'un visiteur sans compte, depuis la page d'accueil. */
class VisitorTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2027-01-10 12:00');
        $this->seed(ReferenceDataSeeder::class);
        $this->agent = User::factory()->role(Role::FederationAgent)->create();
    }

    /** @param array<string, mixed> $changes */
    private function event(string $title, array $changes = [], bool $publish = true): Event
    {
        $events = app(EventService::class);
        $event = $events->create($this->agent, [
            'type' => 'seminar', 'title' => $title, 'region_id' => Region::firstWhere('code', 'CEN')->id, 'city' => 'Yaoundé',
            'starts_on' => '2027-03-14', 'ends_on' => '2027-03-15', 'entry_deadline' => '2027-02-28', ...$changes,
        ]);

        return $publish ? $events->publish($this->agent, $event) : $event;
    }

    public function test_every_page_offered_to_a_visitor_opens_without_an_account(): void
    {
        $home = $this->get('/')->assertOk()->assertSee('Se connecter')->assertSee('Aucun combat en ce moment')->assertSee('action="'.route('search').'"', false);

        foreach (Navigation::visitor() as $link) {
            $home->assertSee('href="'.route($link['route']).'"', false);
            $this->get(route($link['route']))->assertOk()->assertSee('href="'.route('home').'"', false);
        }

        $this->get('/connexion')->assertOk()->assertSee('Retour au site public');
    }

    public function test_the_home_page_follows_the_language_and_the_account(): void
    {
        $this->withCookie(Language::COOKIE, 'en')->get('/')->assertSee('Cameroonian judo, live and all in one place.')->assertSee('Black belt');
        $this->withCookie(Language::COOKIE, 'fr')->actingAs($this->agent)->get('/')->assertOk()->assertSee('Mon espace')->assertDontSee('Créer un compte');
    }

    public function test_the_home_calendar_shows_only_upcoming_public_events_by_type(): void
    {
        $this->event('Séminaire publié');
        $this->event('Passage publié', ['type' => 'dan_exam']);
        $this->event('Brouillon caché', publish: false);
        $this->event('Stage de janvier', ['starts_on' => '2027-01-12', 'ends_on' => '2027-01-12', 'entry_deadline' => '2027-01-11']);
        $this->travelTo('2027-01-20 12:00');

        Livewire::test(UpcomingEvents::class)->assertSee('Séminaire publié')->assertSee('Passage publié')->assertDontSee('Brouillon caché')->assertDontSee('Stage de janvier')
            ->set('type', 'dan_exam')->assertSee('Passage publié')->assertDontSee('Séminaire publié')
            ->set('type', 'meeting')->assertSee('Aucun événement à venir');
    }
}
