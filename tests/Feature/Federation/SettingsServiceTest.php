<?php

namespace Tests\Feature\Federation;

use App\Enums\FeeType;
use App\Enums\ReferenceList;
use App\Enums\Role;
use App\Models\AgeCategory;
use App\Models\AuditLog;
use App\Models\Fee;
use App\Models\Region;
use App\Models\Season;
use App\Models\User;
use App\Models\WeightCategory;
use App\Services\Federation\SettingsService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SettingsServiceTest extends TestCase
{
    use RefreshDatabase;

    private SettingsService $settings;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-27');
        $this->seed(ReferenceDataSeeder::class);
        $this->settings = app(SettingsService::class);
        $this->admin = User::factory()->role(Role::Administrator)->create();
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

    public function test_reference_data_can_be_seeded_twice_without_losing_changes(): void
    {
        Region::firstWhere('code', 'LIT')->update(['active' => false]);
        $this->seed(ReferenceDataSeeder::class);

        $this->assertSame(10, Region::count());
        $this->assertSame(14, WeightCategory::count());
        $this->assertFalse(Region::firstWhere('code', 'LIT')->active);
        $this->assertSame('2026-2027', $this->settings->currentSeason()->name);
        $this->assertSame(0, Fee::where('active', true)->count());
    }

    public function test_current_season_includes_its_first_and_last_day(): void
    {
        foreach (['2026-09-01 00:00' => true, '2027-08-31 23:59' => true, '2027-09-01 00:00' => false] as $date => $expected) {
            $this->travelTo($date);
            $this->assertSame($expected, $this->settings->currentSeason() !== null, $date);
        }
    }

    public function test_next_season_copies_fees_and_is_prepared_once(): void
    {
        $current = $this->settings->currentSeason();
        $this->settings->updateFees($this->admin, $current, ['athlete_licence' => ['amount' => '5000', 'active' => true]]);
        $next = $this->settings->prepareNextSeason($this->admin);

        $this->assertSame(['2027-2028', '2027-09-01', '2028-08-31'], [$next->name, $next->starts_on->toDateString(), $next->ends_on->toDateString()]);
        $this->settings->updateFees($this->admin, $next, ['athlete_licence' => ['amount' => 6000]]);
        $amount = fn (Season $season) => $season->fees()->firstWhere('type', FeeType::AthleteLicence)->amount;
        $this->assertSame([5000, 6000], [$amount($current), $amount($next)]);
        $this->assertInvalid('season', fn () => $this->settings->prepareNextSeason($this->admin));
    }

    public function test_seasons_do_not_overlap_and_past_ones_are_locked(): void
    {
        $current = $this->settings->currentSeason();
        $next = $this->settings->prepareNextSeason($this->admin);
        $this->assertInvalid('starts_on', fn () => $this->settings->updateSeason($this->admin, $next, ['starts_on' => '2027-08-31', 'ends_on' => '2028-08-31']));

        $this->travelTo('2027-10-01');
        $this->assertInvalid('season', fn () => $this->settings->updateFees($this->admin, $current, []));
    }

    public function test_entries_are_added_changed_and_audited(): void
    {
        $lit = Region::firstWhere('code', 'LIT');
        $this->settings->saveEntries($this->admin, ReferenceList::Regions, [
            ['id' => $lit->id, 'code' => 'LIT', 'name' => 'Littoral', 'active' => false],
            ['id' => null, 'code' => 'dia', 'name' => ' Diaspora ', 'active' => true],
        ]);

        $this->assertFalse($lit->refresh()->active);
        $this->assertSame('Diaspora', Region::firstWhere('code', 'DIA')->name);
        $this->assertCount(2, AuditLog::where('action', 'parametres.modification')->sole()->details['lignes']);
        $this->assertNotContains('LIT', $this->settings->entries(ReferenceList::Regions, onlyActive: true)->pluck('code'));
    }

    public function test_invalid_and_duplicate_entries_change_nothing(): void
    {
        $seniors = AgeCategory::firstWhere('name', 'Seniors')->id;
        $region = ['id' => null, 'code' => 'NEW', 'name' => 'Nouvelle', 'active' => true];

        $this->assertInvalid('rows.1.name', fn () => $this->settings->saveEntries($this->admin, ReferenceList::Regions, [$region, [...$region, 'code' => 'XX', 'name' => 'littoral']]));
        $this->assertInvalid('rows.0.id', fn () => $this->settings->saveEntries($this->admin, ReferenceList::Regions, [[...$region, 'id' => 'inconnu']]));
        $this->assertInvalid('rows.0.max_age', fn () => $this->settings->saveEntries($this->admin, ReferenceList::AgeCategories, [['name' => 'X', 'min_age' => 10, 'max_age' => 8]]));
        $this->assertInvalid('rows.0.age_category_id', fn () => $this->settings->saveEntries($this->admin, ReferenceList::WeightCategories, [
            ['age_category_id' => $seniors, 'sex' => 'M', 'limit_kg' => '73', 'is_over' => false],
        ]));
        $this->assertSame(10, Region::count());
        $this->assertSame(14, WeightCategory::count());
    }

    public function test_only_an_administrator_changes_settings(): void
    {
        $agent = User::factory()->role(Role::FederationAgent)->create();
        $season = $this->settings->currentSeason();

        foreach ([
            fn () => $this->settings->prepareNextSeason($agent),
            fn () => $this->settings->updateSeason($agent, $season, []),
            fn () => $this->settings->updateFees($agent, $season, []),
            fn () => $this->settings->saveEntries($agent, ReferenceList::Grades, []),
        ] as $action) {
            try {
                $action();
                $this->fail('Un agent ne doit pas modifier les paramètres');
            } catch (AuthorizationException) {
            }
        }
        $this->assertSame(1, Season::count());
    }
}
