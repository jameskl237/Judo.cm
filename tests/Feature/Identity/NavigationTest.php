<?php

namespace Tests\Feature\Identity;

use App\Enums\Role;
use App\Models\User;
use App\Services\Identity\Navigation;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Navigation du téléphone : barre du bas, retour et menu « Plus ». */
class NavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(ReferenceDataSeeder::class);
    }

    public function test_the_bottom_bar_follows_the_role(): void
    {
        $agent = User::factory()->role(Role::FederationAgent)->create();
        $athlete = User::factory()->role(Role::Athlete)->create();

        $this->assertSame(['licences', 'events', 'athletes'], array_column(Navigation::shortcuts($agent), 'route'));
        $this->assertSame(['orders', 'calendar', 'judokas'], array_column(Navigation::shortcuts($athlete), 'route'));
    }

    public function test_a_secondary_screen_leads_back_to_its_parent(): void
    {
        $this->actingAs(User::factory()->role(Role::FederationAgent)->create());
        $back = fn (string $route): string => '<a href="'.route($route).'" class="-mt-2';

        $this->get('/clubs/nouveau')->assertOk()->assertSee($back('clubs'), false);
        $this->get('/clubs')->assertOk()->assertSee($back('menu'), false);
        $this->get('/licences')->assertOk()->assertDontSee('class="-mt-2', false);
    }

    public function test_the_menu_explains_only_the_permitted_screens(): void
    {
        $this->actingAs(User::factory()->role(Role::Athlete)->create())->get('/menu')->assertOk()
            ->assertSee('Comment ça marche')->assertSee('Fiches publiques des athlètes')->assertDontSee('Tarifs, saisons, catégories et grades');
    }
}
