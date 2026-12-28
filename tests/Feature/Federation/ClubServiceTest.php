<?php

namespace Tests\Feature\Federation;

use App\Enums\AccountStatus;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Club;
use App\Models\Region;
use App\Models\User;
use App\Notifications\InvitationNotification;
use App\Services\Federation\ClubService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ClubServiceTest extends TestCase
{
    use RefreshDatabase;

    private ClubService $clubs;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('public');
        $this->clubs = app(ClubService::class);
        $this->agent = User::factory()->role(Role::FederationAgent)->create();
    }

    private function input(array $data = []): array
    {
        $region = Region::firstOrCreate(['code' => 'SUD'], ['name' => 'Sud']);

        return ['name' => 'Club Z', 'city' => 'Kribi', 'region_id' => $region->id, ...$data];
    }

    private function assertInvalid(string $key, callable $action): void
    {
        try {
            $action();
            $this->fail("Une erreur sur $key était attendue");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }

    public function test_creating_a_club_invites_its_manager(): void
    {
        $club = $this->clubs->create($this->agent, $this->input(), ['last_name' => 'Z', 'first_name' => 'Ada', 'email' => 'Z@example.com']);

        $this->assertSame('z@example.com', $club->manager->email);
        $this->assertSame(AccountStatus::Invited, $club->manager->status);
        Notification::assertSentTo($club->manager, InvitationNotification::class);
        $this->assertTrue(AuditLog::where(['action' => 'club.creation', 'subject_id' => $club->id])->exists());
    }

    public function test_initials_use_the_acronym_then_the_words_of_the_name(): void
    {
        $initials = fn (array $data): string => (new Club($data))->initials;
        $this->assertSame(['CA', 'DO', 'ÉT', 'JC'], [
            $initials(['name' => 'Club A']), $initials(['name' => 'Dojo']), $initials(['name' => 'Étoile Thé']), $initials(['name' => 'Club A', 'acronym' => 'JCD']),
        ]);
    }

    public function test_an_invalid_manager_cancels_the_whole_creation(): void
    {
        $this->assertInvalid('manager.last_name', fn () => $this->clubs->create($this->agent, $this->input(), ['email' => 'z@example.com']));
        $this->assertSame(0, Club::count());
        $this->assertSame(1, User::count());
    }

    public function test_replacing_the_manager_releases_the_previous_one(): void
    {
        $club = Club::factory()->create();
        $old = User::factory()->role(Role::ClubManager, $club->id)->create();
        $new = User::factory()->role(Role::ClubManager)->create();

        $this->clubs->update($this->agent, $club, [], ['email' => $new->email]);

        $this->assertTrue($club->refresh()->manager->is($new));
        $this->assertCount(1, $new->refresh()->roleAssignments);
        $this->assertNull($old->refresh()->roleAssignments->sole()->scope_id);
    }

    public function test_a_manager_has_one_club_and_a_federal_account_cannot_be_attached_by_an_agent(): void
    {
        $busy = User::factory()->role(Role::ClubManager, Club::factory()->create()->id)->create();
        $admin = User::factory()->role(Role::Administrator)->create();
        $club = Club::factory()->create();

        foreach ([$busy, $admin, $this->agent] as $user) {
            $this->assertInvalid('manager.email', fn () => $this->clubs->update($this->agent, $club, [], ['email' => $user->email]));
        }
        $this->assertNull($club->refresh()->manager);
    }

    public function test_names_are_unique_and_an_inactive_region_is_only_kept_by_its_clubs(): void
    {
        $club = $this->clubs->create($this->agent, $this->input());
        $this->assertInvalid('name', fn () => $this->clubs->create($this->agent, $this->input(['name' => ' Club  Z '])));

        $club->region->update(['active' => false]);
        $this->clubs->update($this->agent, $club, ['city' => 'Ebolowa']);
        $this->assertSame('Ebolowa', $club->refresh()->city);
        $this->assertInvalid('region_id', fn () => $this->clubs->create($this->agent, $this->input(['name' => 'Autre'])));
    }

    public function test_logo_is_replaced_and_non_images_are_refused(): void
    {
        $club = $this->clubs->create($this->agent, $this->input(), null, UploadedFile::fake()->image('a.png'));
        $first = $club->logo_path;
        $this->clubs->update($this->agent, $club, [], null, UploadedFile::fake()->image('b.png'));

        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($club->refresh()->logo_path);
        $this->assertInvalid('logo', fn () => $this->clubs->update($this->agent, $club, [], null, UploadedFile::fake()->create('x.svg', 1, 'image/svg+xml')));
    }

    public static function nonFederalRoles(): array
    {
        return array_map(fn (Role $role) => [$role], array_filter(Role::cases(), fn (Role $role) => ! $role->isFederal()));
    }

    #[DataProvider('nonFederalRoles')]
    public function test_other_roles_cannot_manage_clubs(Role $role): void
    {
        $club = Club::factory()->create();
        $user = User::factory()->role($role, $club->id)->create();
        $this->expectException(AuthorizationException::class);
        $this->clubs->setActive($user, $club, false);
    }
}
