<?php

namespace Tests\Feature\Licences;

use App\Enums\LicenceStatus;
use App\Enums\Role;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\Club;
use App\Models\Fee;
use App\Models\Licence;
use App\Models\User;
use App\Services\Federation\LicenceService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LicenceServiceTest extends TestCase
{
    use RefreshDatabase;

    private LicenceService $licences;

    private Club $club;

    private User $manager;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-28');
        $this->seed(ReferenceDataSeeder::class);
        foreach (['athlete_licence' => 5000, 'youth_licence' => 3000, 'coach_licence' => 10000, 'referee_licence' => 12000] as $type => $amount) {
            Fee::where('type', $type)->update(['amount' => $amount, 'active' => true]);
        }
        $this->licences = app(LicenceService::class);
        $this->club = Club::factory()->create();
        $this->manager = User::factory()->role(Role::ClubManager, $this->club->id)->create();
        $this->agent = User::factory()->role(Role::FederationAgent)->create();
    }

    private function licence(array $athlete = [], ?LicenceStatus $status = null): Licence
    {
        $athlete = Athlete::factory()->create(['club_id' => $this->club->id, ...$athlete]);
        $licence = $this->licences->request($this->manager, ['function' => 'athlete', 'athlete_id' => $athlete->id]);

        if ($status) {
            $licence->forceFill(['status' => $status])->save();
        }

        return $licence;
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

    public function test_a_request_uses_the_fee_of_the_age_reached_this_year_and_keeps_it(): void
    {
        $senior = $this->licence();
        $this->assertSame([5000, LicenceStatus::Requested], [$senior->amount, $senior->status]);
        $this->assertSame(3000, $this->licence(['birth_date' => '2012-01-01'])->amount);
        $this->assertSame(5000, $this->licence(['birth_date' => '2011-12-31'])->amount);

        Fee::where('type', 'athlete_licence')->update(['amount' => 9000]);
        $this->assertSame(5000, $senior->refresh()->amount);
        $this->assertSame(3, AuditLog::where('action', 'licence.demande')->count());
    }

    public function test_one_licence_per_person_and_season(): void
    {
        $licence = $this->licence();
        $again = fn () => $this->licences->request($this->manager, ['function' => 'athlete', 'athlete_id' => $licence->athlete_id]);
        $this->assertInvalid('athlete_id', $again);
    }

    public function test_coach_and_referee_need_an_account_with_the_role(): void
    {
        $request = fn (string $function, string $email) => $this->licences->request($this->manager, ['function' => $function, 'club_id' => $this->club->id, 'email' => $email]);
        $both = User::factory()->role(Role::Coach)->role(Role::Referee)->create(['email' => 'cr@example.com']);

        $this->assertSame([10000, $both->id], [$request('coach', 'CR@example.com')->amount, Licence::sole()->user_id]);
        // Un entraîneur peut aussi être arbitre : une licence par fonction.
        $this->assertSame(12000, $request('referee', 'cr@example.com')->amount);
        $this->assertInvalid('email', fn () => $request('coach', 'cr@example.com'));
        $this->assertInvalid('email', fn () => $request('coach', $this->agent->email));
        $this->assertInvalid('email', fn () => $request('coach', User::factory()->role(Role::Coach, Club::factory()->create()->id)->create()->email));
        $this->assertInvalid('email', fn () => $this->licences->request($this->manager, ['function' => 'coach', 'club_id' => $this->club->id]));
    }

    public function test_closed_fee_disabled_club_and_free_fee(): void
    {
        Fee::where('type', 'youth_licence')->update(['active' => false]);
        $this->assertInvalid('function', fn () => $this->licence(['birth_date' => '2015-01-01']));
        Fee::where('type', 'athlete_licence')->update(['amount' => 0]);
        $this->assertSame(LicenceStatus::Paid, $this->licence()->status);
        $this->club->forceFill(['active' => false])->save();
        $this->assertInvalid('athlete_id', fn () => $this->licence());
    }

    public function test_the_federation_validates_paid_licences_with_successive_numbers(): void
    {
        $this->assertInvalid('status', fn () => $this->licences->approve($this->agent, $this->licence()));
        $numbers = array_map(fn () => $this->licences->approve($this->agent, $this->licence(status: LicenceStatus::Paid))->number, [1, 2]);
        $this->assertSame(['CMR-26-00001', 'CMR-26-00002'], $numbers);
        $this->assertInvalid('status', fn () => $this->licences->approve($this->agent, Licence::firstWhere('number', 'CMR-26-00001')));
        $this->assertSame(2, AuditLog::where(['action' => 'licence.validation', 'actor_id' => $this->agent->id])->count());
    }

    public function test_a_refusal_needs_a_reason_and_can_be_presented_again_without_paying(): void
    {
        $licence = $this->licence(status: LicenceStatus::Paid);
        $this->assertInvalid('reason', fn () => $this->licences->refuse($this->agent, $licence, '  '));
        $licence = $this->licences->refuse($this->agent, $licence, 'Photo illisible');
        $this->assertSame([LicenceStatus::Refused, 'Photo illisible'], [$licence->status, $licence->refusal_reason]);
        $this->assertSame(LicenceStatus::Paid, $this->licences->resubmit($this->manager, $licence)->status);
        $this->assertNull($this->licences->approve($this->agent, $licence)->refusal_reason);
    }

    public function test_rights_follow_the_club_and_only_the_federation_decides(): void
    {
        $licence = $this->licence(status: LicenceStatus::Paid);
        $stranger = User::factory()->role(Role::ClubManager, Club::factory()->create()->id)->create();
        $refused = AuthorizationException::class;

        $this->assertThrows(fn () => $this->licences->approve($this->manager, $licence), $refused);
        $this->assertThrows(fn () => $this->licences->refuse($this->manager, $licence, 'x'), $refused);
        $this->assertThrows(fn () => $this->licences->resubmit($stranger, $licence), $refused);
        $this->assertThrows(fn () => $this->licences->pay($stranger, $licence, []), $refused);
        $this->assertThrows(fn () => $this->licences->request($stranger, ['function' => 'athlete', 'athlete_id' => $licence->athlete_id]), $refused);
        $this->assertThrows(fn () => $this->licences->request($stranger, ['function' => 'coach', 'club_id' => $this->club->id, 'email' => 'inconnu@example.com']), $refused);
        $this->assertSame([1, 0, 1], [$this->licences->managedBy($this->manager)->count(), $this->licences->managedBy($stranger)->count(), $this->licences->managedBy($this->agent)->count()]);
    }

    public function test_a_licence_expires_the_day_after_the_season_ends(): void
    {
        $licence = $this->licence(status: LicenceStatus::Validated);
        $paid = $this->licence(status: LicenceStatus::Paid);
        $this->licence(status: LicenceStatus::Refused);
        $count = fn (LicenceStatus $status): int => Licence::withStatus($status)->count();

        $this->travelTo('2027-08-31 23:00');
        $this->assertSame([LicenceStatus::Validated, 0, 1], [$licence->fresh()->currentStatus(), $count(LicenceStatus::Expired), $count(LicenceStatus::Validated)]);
        $this->travelTo('2027-09-01 00:00');
        $this->assertSame([LicenceStatus::Expired, 2, 0, 1], [$licence->fresh()->currentStatus(), $count(LicenceStatus::Expired), $count(LicenceStatus::Validated), $count(LicenceStatus::Refused)]);
        $this->assertInvalid('status', fn () => $this->licences->approve($this->agent, $paid));
        $this->assertNull($licence->athlete->currentLicence()->first());
    }
}
