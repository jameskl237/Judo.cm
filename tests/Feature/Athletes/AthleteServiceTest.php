<?php

namespace Tests\Feature\Athletes;

use App\Enums\Role;
use App\Enums\Sex;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\Club;
use App\Models\Grade;
use App\Models\User;
use App\Models\WeightCategory;
use App\Services\Athletes\AthleteService;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AthleteServiceTest extends TestCase
{
    use RefreshDatabase;

    private AthleteService $athletes;

    private Club $club;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-28');
        Storage::fake('local');
        $this->seed(ReferenceDataSeeder::class);
        $this->athletes = app(AthleteService::class);
        $this->club = Club::factory()->create();
        $this->manager = User::factory()->role(Role::ClubManager, $this->club->id)->create();
    }

    private function input(array $data = []): array
    {
        return [
            'last_name' => 'Ngo', 'first_name' => 'Ada', 'birth_date' => '2000-05-10', 'sex' => 'F',
            'grade_id' => Grade::firstWhere('name', '1er dan')->id, 'weight_category_id' => $this->weight('F', 57), 'consent' => true, ...$data,
        ];
    }

    private function weight(string $sex, int $limit): string
    {
        return WeightCategory::firstWhere(['sex' => $sex, 'limit_kg' => $limit, 'is_over' => false])->id;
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

    public function test_a_club_manager_creates_an_athlete_with_a_dated_consent_and_an_audit_entry(): void
    {
        $athlete = $this->athletes->create($this->manager, $this->club, $this->input(['last_name' => '  Ngo   Bell ']));

        $this->assertSame('Ngo Bell', $athlete->last_name);
        $this->assertTrue($athlete->club->is($this->club));
        $this->assertTrue($athlete->consented_at->isToday());
        $log = AuditLog::sole();
        $this->assertSame(['athlete.creation', $athlete->id, $this->manager->id], [$log->action, $log->subject_id, $log->actor_id]);
        $this->assertStringNotContainsString('Ngo', json_encode($log->details));
    }

    public function test_consent_is_required(): void
    {
        $this->assertInvalid('consent', fn () => $this->athletes->create($this->manager, $this->club, $this->input(['consent' => false])));
        $this->assertDatabaseEmpty('athletes');
    }

    public function test_a_minor_needs_a_guardian_until_the_eighteenth_birthday(): void
    {
        $minor = $this->input(['birth_date' => '2008-12-29']);
        $this->assertInvalid('guardian_name', fn () => $this->athletes->create($this->manager, $this->club, $minor));
        $this->assertInvalid('guardian_consent', fn () => $this->athletes->create($this->manager, $this->club, [...$minor, 'guardian_name' => 'Parent']));
        $athlete = $this->athletes->create($this->manager, $this->club, [...$minor, 'guardian_name' => 'Parent', 'guardian_consent' => true]);
        $this->assertNotNull($athlete->guardian_consented_at);

        // Un autre tuteur doit donner son propre accord ; le reste de la fiche se modifie sans le redemander.
        $this->assertInvalid('guardian_consent', fn () => $this->athletes->update($this->manager, $athlete, ['guardian_name' => 'Autre']));
        $this->assertSame('Eva', $this->athletes->update($this->manager, $athlete, ['first_name' => 'Eva'])->first_name);

        $adult = $this->athletes->create($this->manager, $this->club, $this->input(['birth_date' => '2008-12-28']));
        $this->assertNull($adult->guardian_consented_at);
    }

    public function test_the_age_category_is_computed_and_follows_the_year(): void
    {
        $category = fn (string $date): ?string => app(AthleteService::class)->ageCategory(new Athlete(['birth_date' => $date]))?->name;

        $this->assertSame([null, 'Benjamins', 'Minimes', 'Cadets (U18)', 'Juniors (U21)', 'Seniors'], [
            $category('2020-01-01'), $category('2015-12-31'), $category('2013-01-01'), $category('2009-12-31'), $category('2008-12-31'), $category('2005-01-01'),
        ]);
        $this->travelTo('2027-01-01');
        $this->assertSame('Juniors (U21)', $category('2009-12-31'));
    }

    public function test_the_weight_category_must_match_sex_and_age(): void
    {
        $this->assertInvalid('weight_category_id', fn () => $this->athletes->create($this->manager, $this->club, $this->input(['weight_category_id' => $this->weight('M', 73)])));
        $this->assertInvalid('weight_category_id', fn () => $this->athletes->create($this->manager, $this->club, $this->input(['weight_category_id' => null])));

        // Aucune catégorie n'est définie pour cet âge : la fiche se crée sans.
        $child = $this->input(['birth_date' => '2015-01-01', 'weight_category_id' => null, 'guardian_name' => 'Parent', 'guardian_consent' => true]);
        $this->assertCount(0, $this->athletes->weightCategories(new CarbonImmutable('2015-01-01'), Sex::Female));
        $this->assertNull($this->athletes->create($this->manager, $this->club, $child)->weight_category_id);
    }

    public function test_the_same_person_is_not_registered_twice(): void
    {
        $athlete = $this->athletes->create($this->manager, $this->club, $this->input());
        $agent = User::factory()->role(Role::FederationAgent)->create();

        $this->assertInvalid('last_name', fn () => $this->athletes->create($agent, Club::factory()->create(), $this->input()));
        $this->athletes->update($this->manager, $athlete, $this->input());
        $this->athletes->create($this->manager, $this->club, $this->input(['birth_date' => '2000-05-11']));
        $this->assertDatabaseCount('athletes', 2);
    }

    public function test_a_manager_is_limited_to_their_club_and_the_federation_is_not(): void
    {
        $other = Athlete::factory()->create();
        $this->assertSame(0, $this->athletes->managedBy($this->manager)->count());

        $agent = User::factory()->role(Role::FederationAgent)->create();
        $this->assertSame(1, $this->athletes->managedBy($agent)->count());
        $this->athletes->create($agent, $this->club, $this->input());

        $refused = [$this->manager, User::factory()->role(Role::Athlete)->create(), User::factory()->role(Role::Coach, $other->club_id)->create(), User::factory()->role(Role::ClubManager)->create()];
        foreach ($refused as $user) {
            $this->assertThrows(fn () => $this->athletes->create($user, $other->club, $this->input()), AuthorizationException::class);
            $this->assertThrows(fn () => $this->athletes->update($user, $other, ['first_name' => 'X']), AuthorizationException::class);
        }
    }

    public function test_a_disabled_club_receives_no_athlete(): void
    {
        $this->club->forceFill(['active' => false])->save();
        $this->assertInvalid('club_id', fn () => $this->athletes->create($this->manager, $this->club, $this->input()));
    }

    public function test_the_photo_is_private_and_replaced(): void
    {
        $athlete = $this->athletes->create($this->manager, $this->club, $this->input(), UploadedFile::fake()->image('a.jpg'));
        $old = $athlete->photo_path;
        Storage::disk('local')->assertExists($old);

        $athlete = $this->athletes->update($this->manager, $athlete, [], UploadedFile::fake()->image('b.png'));
        Storage::disk('local')->assertMissing($old)->assertExists($athlete->photo_path);
        $this->assertInvalid('photo', fn () => $this->athletes->update($this->manager, $athlete, [], UploadedFile::fake()->create('x.pdf', 10)));
    }

    public function test_search_matches_every_word_in_any_order(): void
    {
        Athlete::factory()->create(['last_name' => 'Ngo Bell', 'first_name' => 'Ada']);
        Athlete::factory()->create(['last_name' => 'Ngo', 'first_name' => 'Eva']);

        $this->assertSame([2, 1, 1, 0], array_map(fn (string $q): int => Athlete::search($q)->count(), ['', 'ada ngo', 'BELL', 'ada eva']));
    }
}
