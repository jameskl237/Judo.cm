<?php

namespace Tests\Feature\Athletes;

use App\Enums\Role;
use App\Livewire\Athletes\PublicProfile;
use App\Livewire\Athletes\PublicSearch;
use App\Models\Athlete;
use App\Models\User;
use App\Services\Athletes\FollowService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Suivre un judoka favori (ATH-09) ; l'alerte à l'appel est dans CallTest. */
class FollowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(ReferenceDataSeeder::class);
    }

    public function test_a_visitor_signs_in_then_follows_and_finds_the_judoka_again(): void
    {
        [$chosen, $other] = [Athlete::factory()->create(['last_name' => 'Mballa']), Athlete::factory()->create(['last_name' => 'Zambo'])];
        Livewire::test(PublicProfile::class, ['athlete' => $chosen])->assertSee('Suivre ce judoka')->call('follow')->assertRedirect('/connexion');
        $this->assertSame(route('judokas.show', $chosen), session('url.intended'));
        Livewire::test(PublicProfile::class, ['athlete' => $chosen])->call('unfollow')->assertStatus(401);

        $user = User::factory()->role(Role::Buyer)->create();
        $this->actingAs($user)->get('/judokas')->assertDontSee('Ceux que je suis');
        $page = Livewire::test(PublicProfile::class, ['athlete' => $chosen])->call('follow')->call('follow')->assertHasNoErrors()->assertSee('Ne plus suivre ce judoka');
        $this->assertSame([$chosen->id], $user->followedAthletes()->pluck('athletes.id')->all());
        $this->get('/judokas')->assertSee('Ceux que je suis (1)')->assertSee('Zambo')->assertSeeLivewire('identity.alerts');
        Livewire::test(PublicSearch::class)->call('filter', true)->assertSee('Mballa')->assertDontSee($other->full_name);

        $page->call('unfollow')->assertSee('Suivre ce judoka');
        $this->assertSame(0, $user->followedAthletes()->count());
        Livewire::test(PublicSearch::class)->set('followed', true)->assertSee('Ouvrez la fiche')->assertDontSee('Mballa');
    }

    public function test_the_number_of_followed_judokas_is_limited(): void
    {
        $user = User::factory()->role(Role::Buyer)->create();
        $user->followedAthletes()->attach(Athlete::factory()->count(FollowService::MAX_FOLLOWED)->create());
        Livewire::actingAs($user)->test(PublicProfile::class, ['athlete' => Athlete::factory()->create()])->call('follow')->assertHasErrors('follow');
        $this->assertSame(FollowService::MAX_FOLLOWED, $user->followedAthletes()->count());
    }
}
