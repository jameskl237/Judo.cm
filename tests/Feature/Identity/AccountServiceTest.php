<?php

namespace Tests\Feature\Identity;

use App\Enums\AccessLevel;
use App\Enums\AccountStatus;
use App\Enums\Module;
use App\Enums\Role;
use App\Enums\ScopeType;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\InvitationNotification;
use App\Services\Identity\AccessService;
use App\Services\Identity\AccountService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccountServiceTest extends TestCase
{
    use RefreshDatabase;

    private AccountService $accounts;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->accounts = app(AccountService::class);
    }

    private function user(Role $role, ?string $scope = null): User
    {
        return User::factory()->role($role, $scope)->create();
    }

    private function invite(User $actor, array $roles): User
    {
        return $this->accounts->invite($actor, ['last_name' => 'R', 'first_name' => 'Arbitre', 'email' => 'r@example.com'], $roles);
    }

    public function test_invitation_is_single_use_and_activates_the_account(): void
    {
        $user = $this->invite($this->user(Role::FederationAgent), ['referee']);
        $this->assertSame(AccountStatus::Invited, $user->status);
        $token = basename(Notification::sent($user, InvitationNotification::class)->first()->url);

        $this->accounts->acceptInvitation($user->id, $token, 'motdepasse1', true);
        $this->assertTrue($user->refresh()->isActive());
        $this->assertNotNull($user->consented_at);

        $this->expectException(ValidationException::class);
        $this->accounts->acceptInvitation($user->id, $token, 'motdepasse2', true);
    }

    public function test_invitation_expires(): void
    {
        $user = $this->invite($this->user(Role::Administrator), ['referee']);
        $token = basename(Notification::sent($user, InvitationNotification::class)->first()->url);
        $this->travel(73)->hours();
        $this->assertNull($this->accounts->findInvitation($user->id, $token));
    }

    public static function forbidden(): array
    {
        return [
            'agent → administrateur' => [Role::FederationAgent, 'administrator'],
            'agent → agent' => [Role::FederationAgent, 'federation_agent'],
            'club → athlète' => [Role::ClubManager, 'athlete'],
            'staff → arbitre' => [Role::TechnicalStaff, 'referee'],
        ];
    }

    #[DataProvider('forbidden')]
    public function test_roles_cannot_be_escalated(Role $actor, string $role): void
    {
        $this->expectException(AuthorizationException::class);
        $this->invite($this->user($actor), [$role]);
    }

    public function test_agent_cannot_touch_federal_accounts_nor_anyone_their_own(): void
    {
        $agent = $this->user(Role::FederationAgent);
        $admin = $this->user(Role::Administrator);

        foreach ([[$agent, $admin], [$agent, $agent], [$admin, $admin]] as [$actor, $target]) {
            foreach (['disable', 'resetAccess', 'enable'] as $method) {
                try {
                    $this->accounts->$method($actor, $target);
                    $this->fail("$method aurait dû être refusé");
                } catch (AuthorizationException) {
                }
            }
        }
        $this->assertTrue($admin->refresh()->isActive());
        $this->accounts->disable($admin, $agent);
        $this->assertFalse($agent->refresh()->isActive());
    }

    public function test_changing_roles_keeps_existing_scopes_and_is_audited(): void
    {
        $agent = $this->user(Role::FederationAgent);
        $target = $this->user(Role::ClubManager, '01hzzzzzzzzzzzzzzzzzzzzzzz');

        $this->accounts->updateRoles($agent, $target, ['club_manager', 'referee']);

        $this->assertEqualsCanonicalizing(['club_manager', 'referee'], array_column($target->refresh()->roles(), 'value'));
        $this->assertSame('01hzzzzzzzzzzzzzzzzzzzzzzz', $target->roleAssignments->firstWhere('role', Role::ClubManager)->scope_id);
        $log = AuditLog::where('action', 'compte.roles')->sole();
        $this->assertSame(['referee'], $log->details['ajoutes']);

        $this->expectException(LogicException::class);
        $log->delete();
    }

    public function test_disabling_revokes_every_access(): void
    {
        $target = $this->user(Role::Referee);
        $target->createToken('téléphone');
        $this->accounts->disable($this->user(Role::President), $target);
        $this->assertSame(0, $target->tokens()->count());
    }

    public function test_permissions_are_limited_by_scope(): void
    {
        $access = app(AccessService::class);
        $a = '01haaaaaaaaaaaaaaaaaaaaaaa';
        $b = '01hbbbbbbbbbbbbbbbbbbbbbbb';
        $club = $this->user(Role::ClubManager, $a);
        $staff = $this->user(Role::TechnicalStaff, $a);
        $unattached = $this->user(Role::ClubManager);
        $athlete = $this->user(Role::Athlete);

        $this->assertTrue($access->allows($club, Module::Athletes, AccessLevel::Contribute, ScopeType::Club, $a));
        $this->assertFalse($access->allows($club, Module::Athletes, AccessLevel::Contribute, ScopeType::Club, $b));
        $this->assertFalse($access->allows($club, Module::Athletes, AccessLevel::Contribute));
        $this->assertFalse($access->allows($club, Module::Athletes, AccessLevel::Manage, ScopeType::Club, $a));
        $this->assertFalse($access->allows($unattached, Module::Athletes, AccessLevel::Contribute, ScopeType::Club, $a));
        $this->assertTrue($access->allows($staff, Module::Competition, AccessLevel::Manage, ScopeType::Event, $a));
        $this->assertFalse($access->allows($staff, Module::Competition, AccessLevel::Manage, ScopeType::Event, $b));
        $this->assertTrue($access->allows($athlete, Module::Athletes, AccessLevel::Contribute, ScopeType::Own, $athlete->id));
        $this->assertFalse($access->allows($athlete, Module::Athletes, AccessLevel::Contribute, ScopeType::Own, $club->id));
        $this->assertFalse($access->allows($athlete, Module::Admin, AccessLevel::View));
    }
}
