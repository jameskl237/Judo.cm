<?php

namespace Tests\Feature\Events;

use App\Enums\AccountStatus;
use App\Enums\EntryStatus;
use App\Enums\EventStatus;
use App\Enums\Role;
use App\Enums\ScopeType;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\Club;
use App\Models\Entry;
use App\Models\Event;
use App\Models\User;
use App\Notifications\AnnouncementNotification;
use App\Services\Events\ReminderService;
use App\Services\Identity\AuditJournal;
use App\Services\Identity\AuditLogger;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/** Rappels avant la date limite et le jour de l'événement (EVT-13). */
class ReminderTest extends TestCase
{
    use RefreshDatabase;

    private Club $club;

    private User $manager;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        // Le service signale une erreur et continue : ici, elle doit faire échouer le test.
        Exceptions::fake()->throwOnReport();
        $this->withoutVite();
        $this->seed(ReferenceDataSeeder::class);
        $this->travelTo('2027-02-20 10:00');
        $this->club = Club::factory()->create(['name' => 'Club Bonanjo']);
        $this->manager = User::factory()->role(Role::ClubManager, $this->club->id)->create();
        $this->event = $this->event();
    }

    /** @param array<string, mixed> $values */
    private function event(array $values = []): Event
    {
        $event = (new Event)->forceFill([
            'type' => 'competition', 'title' => 'Championnat national', 'region_id' => $this->club->region_id, 'city' => 'Yaoundé', 'starts_on' => '2027-03-14',
            'ends_on' => '2027-03-15', 'entry_deadline' => '2027-03-05', 'status' => EventStatus::Published, 'published_at' => now(), ...$values,
        ]);
        $event->save();

        return $event;
    }

    /** @param array<string, mixed> $values */
    private function entry(array $values = [], EntryStatus $status = EntryStatus::Validated): Entry
    {
        $entry = (new Entry)->forceFill([
            'function' => 'athlete', 'event_id' => $this->event->id, 'club_id' => $this->club->id, 'status' => $status, 'video_consented_at' => now(),
            ...($values ?: ['athlete_id' => Athlete::factory()->create(['club_id' => $this->club->id])->id]),
        ]);
        $entry->save();

        return $entry;
    }

    private function remind(string $time): int
    {
        $this->travelTo($time);

        return app(ReminderService::class)->sendDue();
    }

    /** @return list<string> */
    private function bodies(User $user): array
    {
        return $user->notifications()->reorder('created_at')->get()->map(fn ($notification) => $notification->data['body'])->all();
    }

    public function test_a_club_without_entries_is_reminded_three_days_before_and_on_the_eve(): void
    {
        $this->assertSame(0, $this->remind('2027-03-01 09:00'));
        $this->assertSame(1, $this->remind('2027-03-02 09:00'));
        $this->assertSame(0, $this->remind('2027-03-02 10:00'));
        $this->assertSame(0, $this->remind('2027-03-03 09:00'));
        $this->assertSame(1, $this->remind('2027-03-04 09:00'));
        $this->assertSame(0, $this->remind('2027-03-05 09:00'));
        $this->assertSame(0, $this->remind('2027-03-06 09:00'));

        $this->assertSame([
            "Championnat national · Club Bonanjo n'a engagé personne. Dernier jour : vendredi 5 mars.",
            "Championnat national · Club Bonanjo n'a engagé personne. Dernier jour : demain.",
        ], $this->bodies($this->manager));
        $this->assertSame([1, 1], DB::table('event_reminders')->pluck('recipients_count')->all());
        $log = AuditLog::where('action', 'evenement.rappel_limite')->firstOrFail();
        $this->assertNull($log->actor_id);
        $this->assertSame('Rappel avant la date limite', AuditJournal::label($log));
    }

    public function test_only_clubs_with_something_left_to_do_are_reminded(): void
    {
        $this->entry(status: EntryStatus::Unpaid);
        $this->entry(status: EntryStatus::Unpaid);
        $this->entry();
        $ready = User::factory()->role(Role::ClubManager, ($club = Club::factory()->create())->id)->create();
        $this->entry(['club_id' => $club->id, 'athlete_id' => Athlete::factory()->create()->id], EntryStatus::Pending);
        $withdrawn = User::factory()->role(Role::ClubManager, ($other = Club::factory()->create(['name' => 'Club Retiré']))->id)->create();
        $this->entry(['club_id' => $other->id, 'athlete_id' => Athlete::factory()->create()->id], EntryStatus::Withdrawn);
        $closed = User::factory()->role(Role::ClubManager, Club::factory()->create(['active' => false])->id)->create();
        $disabled = User::factory()->role(Role::ClubManager, Club::factory()->create()->id)->create(['status' => AccountStatus::Disabled]);
        $others = collect([Role::Administrator, Role::President, Role::FederationAgent, Role::Referee, Role::Coach, Role::Athlete])
            ->map(fn (Role $role) => User::factory()->role($role)->create());

        $this->assertSame(2, $this->remind('2027-03-02 09:00'));
        $this->assertSame('2 engagements à payer', $this->manager->notifications()->sole()->data['title']);
        $this->assertStringContainsString("Club Retiré n'a engagé personne", $this->bodies($withdrawn)[0]);
        foreach ([$ready, $closed, $disabled, ...$others] as $user) {
            $this->assertSame([], $this->bodies($user));
        }
    }

    public function test_drafts_cancelled_events_and_events_without_a_deadline_send_nothing(): void
    {
        $this->event->forceFill(['status' => EventStatus::Cancelled])->save();
        $this->event(['status' => EventStatus::Draft, 'published_at' => null]);
        $this->event(['type' => 'meeting', 'entry_deadline' => null]);

        $this->assertSame(0, $this->remind('2027-03-02 09:00'));
        $this->assertSame(0, $this->remind('2027-03-04 09:00'));
    }

    public function test_a_missed_reminder_is_caught_up_and_a_postponed_deadline_starts_again(): void
    {
        // Serveur arrêté jusqu'au dernier jour : un seul rappel, avec la bonne date.
        $this->assertSame(1, $this->remind('2027-03-05 09:00'));
        $this->assertStringEndsWith("Dernier jour : aujourd'hui.", $this->bodies($this->manager)[0]);

        $this->event->forceFill(['entry_deadline' => '2027-03-08'])->save();
        $this->assertSame(1, $this->remind('2027-03-05 10:00'));
        $this->assertSame(0, $this->remind('2027-03-05 11:00'));
    }

    public function test_the_day_changes_at_midnight_in_douala(): void
    {
        // 23 h 30 UTC le 1er mars : déjà le 2 mars à Douala.
        $this->assertSame(1, $this->remind('2027-03-01 23:30'));
    }

    public function test_on_the_day_everyone_expected_is_reminded_once(): void
    {
        $athlete = User::factory()->role(Role::Athlete)->create();
        $this->entry(['athlete_id' => Athlete::factory()->create(['club_id' => $this->club->id, 'user_id' => $athlete->id])->id]);
        $coach = User::factory()->role(Role::Coach, $this->club->id)->create();
        $this->entry(['user_id' => $coach->id, 'function' => 'coach'], EntryStatus::Validated);
        $referee = User::factory()->role(Role::Referee)->create();
        $this->entry(['user_id' => $referee->id, 'function' => 'referee']);
        $referee->roleAssignments()->create(['role' => Role::Referee, 'scope_type' => ScopeType::Event, 'scope_id' => $this->event->id, 'position' => 'National']);
        $staff = User::factory()->role(Role::TechnicalStaff)->create();
        $staff->roleAssignments()->create(['role' => Role::TechnicalStaff, 'scope_type' => ScopeType::Event, 'scope_id' => $this->event->id, 'position' => 'Table']);
        $refused = User::factory()->role(Role::Coach, $this->club->id)->create();
        $this->entry(['user_id' => $refused->id, 'function' => 'coach'], EntryStatus::Withdrawn);
        $absent = User::factory()->role(Role::ClubManager, Club::factory()->create()->id)->create();

        $this->assertSame(5, $this->remind('2027-03-14 07:00'));
        $this->assertSame(0, $this->remind('2027-03-14 08:00'));
        $this->assertSame(0, $this->remind('2027-03-15 07:00'));

        $this->assertSame(['Yaoundé · Club Bonanjo : 3 personnes attendues.'], $this->bodies($this->manager));
        foreach ([[$athlete, 'Athlète'], [$coach, 'Coach'], [$referee, 'Arbitre'], [$staff, 'Staff technique']] as [$user, $role]) {
            $this->assertSame(["Yaoundé · Votre rôle : {$role}."], $this->bodies($user));
            $this->actingAs($user)->get($user->notifications()->sole()->data['url'])->assertOk();
        }
        $this->assertSame([], [...$this->bodies($refused), ...$this->bodies($absent)]);
    }

    public function test_an_event_in_error_does_not_stop_the_others_and_is_retried(): void
    {
        Exceptions::fake();
        $second = $this->event(['title' => 'Open de Douala', 'starts_on' => '2027-03-20', 'ends_on' => '2027-03-20']);
        $audit = $this->partialMock(AuditLogger::class);
        $audit->shouldReceive('record')->andReturnUsing(fn ($action, $actor, $event) => $event->is($this->event) ? throw new RuntimeException('Panne') : null);
        $this->assertSame(1, $this->remind('2027-03-02 09:00'));
        Exceptions::assertReported(RuntimeException::class);
        // Rien n'est resté à moitié fait pour l'événement en erreur.
        $this->assertSame([$second->id], DB::table('event_reminders')->pluck('event_id')->all());
        $this->assertCount(1, $this->bodies($this->manager));

        $this->app->forgetInstance(AuditLogger::class);
        $this->assertSame(1, $this->remind('2027-03-02 10:00'));
    }

    public function test_an_email_copy_is_queued_and_the_command_is_scheduled(): void
    {
        Queue::fake();
        $this->travelTo('2027-03-02 09:00');
        $this->artisan('evenements:rappels')->expectsOutput('Rappels envoyés : 1')->assertSuccessful();
        Queue::assertPushed(fn (SendQueuedNotifications $job) => $job->notification instanceof AnnouncementNotification);

        $task = collect(app(Schedule::class)->events())->sole(fn ($task) => str_contains((string) $task->command, 'evenements:rappels'));
        $this->assertSame('Africa/Douala', $task->timezone);
        foreach (['2027-03-02 05:00' => false, '2027-03-02 06:00' => true, '2027-03-02 19:00' => true, '2027-03-02 21:00' => false] as $utc => $runs) {
            $this->travelTo($utc);
            $this->assertSame($runs, $task->isDue(app()), $utc);
        }
    }
}
