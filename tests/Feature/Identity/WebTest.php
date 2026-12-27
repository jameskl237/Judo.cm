<?php

namespace Tests\Feature\Identity;

use App\Enums\Role;
use App\Livewire\Identity\AcceptInvitation;
use App\Livewire\Identity\Accounts;
use App\Livewire\Identity\InviteAccount;
use App\Livewire\Identity\Login;
use App\Livewire\Identity\LoginCode;
use App\Livewire\Identity\MyAccount;
use App\Models\User;
use App\Notifications\InvitationNotification;
use App\Notifications\SecurityCodeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class WebTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
    }

    public function test_guest_pages_open_and_private_pages_redirect(): void
    {
        foreach (['/connexion', '/inscription', '/mot-de-passe-oublie', '/mot-de-passe/x', '/invitation/x/y'] as $url) {
            $this->get($url)->assertOk();
        }
        foreach (['/tableau-de-bord', '/mon-compte', '/comptes', '/comptes/inviter'] as $url) {
            $this->get($url)->assertRedirect('/connexion');
        }
    }

    public function test_simple_login(): void
    {
        $user = User::factory()->role(Role::Athlete)->create();
        Livewire::test(Login::class)->set('login', $user->email)->set('password', 'non')->call('submit')->assertHasErrors('login');
        $this->assertGuest();
        Livewire::test(Login::class)->set('login', $user->email)->set('password', 'password')->call('submit')->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->get('/comptes')->assertForbidden();
        $this->get('/mon-compte')->assertOk();
    }

    public function test_federal_login_requires_the_code(): void
    {
        $user = User::factory()->role(Role::Administrator)->create();
        Livewire::test(Login::class)->set('login', $user->email)->set('password', 'password')->call('submit')->assertRedirect(route('login.code'));
        $this->assertGuest();
        $code = Notification::sent($user, SecurityCodeNotification::class)->first()->code;
        Livewire::test(LoginCode::class)->assertDontSee($user->email)->set('code', $code)->call('submit')->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        foreach (['/tableau-de-bord', '/comptes', '/comptes/inviter'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_invite_then_activate(): void
    {
        $this->actingAs(User::factory()->role(Role::FederationAgent)->create());
        Livewire::test(InviteAccount::class)->assertDontSee('Président')
            ->set(['last_name' => 'R', 'first_name' => 'Ada', 'email' => 'r@example.com', 'phone' => '123', 'roles' => ['referee']])
            ->call('submit')->assertHasErrors('phone')
            ->set('phone', '699112233')->call('submit')->assertRedirect(route('accounts'));

        $user = User::firstWhere('email', 'r@example.com');
        $this->assertSame('+237699112233', $user->phone);
        $token = basename(Notification::sent($user, InvitationNotification::class)->first()->url);
        auth()->logout();
        Livewire::test(AcceptInvitation::class, ['user' => $user->id, 'token' => $token])
            ->set('password', 'motdepasse1')->call('submit')->assertHasErrors('consent')
            ->set('consent', true)->call('submit')->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_accounts_screen_enforces_rights_on_the_server(): void
    {
        $admin = User::factory()->role(Role::Administrator)->create();
        $referee = User::factory()->role(Role::Referee)->create();
        $this->actingAs(User::factory()->role(Role::FederationAgent)->create());

        Livewire::test(Accounts::class)->call('select', $referee->id)->set('roles', ['referee', 'coach'])->call('saveRoles')->assertHasNoErrors();
        $this->assertCount(2, $referee->refresh()->roles());
        Livewire::test(Accounts::class)->call('select', $referee->id)->set('roles', ['administrator'])->call('saveRoles')->assertForbidden();
        Livewire::test(Accounts::class)->set('selectedId', $admin->id)->call('disable')->assertForbidden();
    }

    public function test_password_change_and_mandatory_two_factor(): void
    {
        $user = User::factory()->role(Role::President)->create();
        $this->actingAs($user);
        Livewire::test(MyAccount::class)
            ->set(['current_password' => 'non', 'password' => 'nouveaupass1'])->call('changePassword')->assertHasErrors('current_password')
            ->set(['current_password' => 'password', 'password' => 'nouveaupass1'])->call('changePassword')->assertHasNoErrors();
        $this->assertTrue(Hash::check('nouveaupass1', $user->refresh()->password));
        $this->assertTrue($user->requiresTwoFactor());
        $this->get('/mon-compte/donnees')->assertOk()->assertDownload();
    }

    public function test_disabled_account_is_logged_out(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $user->forceFill(['status' => 'disabled'])->save();
        $this->get('/tableau-de-bord')->assertRedirect('/connexion');
        $this->assertGuest();
    }

    public function test_console_command_creates_the_first_administrator(): void
    {
        $this->artisan('compte:creer-admin', ['email' => 'admin@example.com'])->expectsOutputToContain('/invitation/')->assertSuccessful();
        $this->assertTrue(User::sole()->hasRole(Role::Administrator));
        $this->artisan('compte:creer-admin', ['email' => 'admin@example.com'])->assertFailed();
    }
}
