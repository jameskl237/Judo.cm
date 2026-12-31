<?php

namespace Tests\Feature\Federation;

use App\Enums\Role;
use App\Livewire\Athletes\Athletes;
use App\Livewire\Athletes\PublicSearch;
use App\Livewire\Athletes\QuickSearch;
use App\Livewire\Federation\Clubs;
use App\Livewire\Federation\Journal;
use App\Livewire\Identity\Accounts;
use App\Livewire\Licences\Licences;
use App\Livewire\Licences\Payments;
use App\Livewire\Search;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\Fee;
use App\Models\Licence;
use App\Models\User;
use App\Services\Federation\LicenceService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Propositions sous les champs de recherche. */
class SearchSuggestionsTest extends TestCase
{
    use RefreshDatabase;

    private Club $club;

    private Athlete $athlete;

    private User $agent;

    private Licence $licence;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(ReferenceDataSeeder::class);
        Fee::where('type', 'athlete_licence')->update(['amount' => 5000, 'active' => true]);
        $this->club = Club::factory()->create(['name' => 'Dojo Mbappe', 'city' => 'Douala']);
        $this->athlete = Athlete::factory()->create(['club_id' => $this->club->id, 'first_name' => 'Zoe', 'last_name' => 'Mbarga']);
        $this->agent = User::factory()->role(Role::Administrator)->create(['first_name' => 'Zack', 'last_name' => 'Mbida']);
        $this->licence = app(LicenceService::class)->request($this->agent, ['function' => 'athlete', 'athlete_id' => $this->athlete->id]);
        app(LicenceService::class)->pay($this->agent, $this->licence, ['operator' => 'mtn', 'phone' => '670123456']);
    }

    /** @return list<string> */
    private function labels(string $component, string $term): array
    {
        return Livewire::test($component)->set('search', $term)->viewData('suggestions')->pluck('label')->all();
    }

    public function test_each_screen_suggests_existing_items_that_its_own_search_finds(): void
    {
        $this->actingAs($this->agent);

        foreach ([
            [Search::class, 'mbar', 'Zoe Mbarga', 'athletes'], [Search::class, 'dojo', 'Dojo Mbappe', 'clubs'],
            [PublicSearch::class, 'mbar', 'Zoe Mbarga', 'athletes'], [Athletes::class, 'mbar', 'Zoe Mbarga', 'athletes'],
            [Licences::class, 'mbar', 'Zoe Mbarga', 'licences'], [Payments::class, 'mbar', 'Zoe Mbarga', 'payments'],
            [Clubs::class, 'douala', 'Dojo Mbappe', 'clubs'], [Accounts::class, 'mbid', 'Zack Mbida', 'users'],
            [Journal::class, 'mbid', 'Zack Mbida', 'logs'], [Journal::class, 'licence dem', 'Licence demandée', 'logs'],
        ] as [$component, $term, $label, $results]) {
            $this->assertContains($label, $this->labels($component, $term), "$component : $term");
            $found = Livewire::test($component)->set('search', $label)->viewData($results);
            $this->assertNotEmpty($found, "$component ne retrouve pas : $label");
        }
    }

    public function test_suggestions_start_at_two_letters_and_drop_duplicates(): void
    {
        Athlete::factory()->create(['club_id' => $this->club->id, 'first_name' => 'Zoe', 'last_name' => 'Mbarga', 'birth_date' => '1999-01-01']);

        $this->assertSame([], $this->labels(PublicSearch::class, 'm'));
        $this->assertSame(['Zoe Mbarga'], $this->labels(PublicSearch::class, 'mbarga'));
        $this->assertSame([], $this->labels(PublicSearch::class, 'inconnu'));
    }

    public function test_a_club_manager_only_gets_suggestions_from_the_club(): void
    {
        $this->actingAs(User::factory()->role(Role::ClubManager, Club::factory()->create()->id)->create());

        foreach ([Athletes::class, QuickSearch::class, Licences::class, Payments::class] as $component) {
            $this->assertSame([], $this->labels($component, 'mbarga'), $component);
        }
        $this->actingAs(User::factory()->role(Role::ClubManager, $this->club->id)->create());
        $this->assertSame(['Zoe Mbarga'], $this->labels(QuickSearch::class, 'mbarga'));
        $this->get('/athletes')->assertOk()->assertSeeLivewire(QuickSearch::class);
    }
}
