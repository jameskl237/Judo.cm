<?php

namespace Tests\Feature\Media;

use App\Contracts\VideoProvider;
use App\Enums\EntryStatus;
use App\Enums\Role;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\Contest;
use App\Models\Entry;
use App\Models\Event;
use App\Models\Region;
use App\Models\User;
use App\Models\VideoStream;
use App\Models\WeighIn;
use App\Models\WeightCategory;
use App\Services\Competition\DrawService;
use App\Services\Competition\ScheduleService;
use App\Services\Events\EventService;
use App\Services\Media\VideoStreamService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

abstract class MediaTestCase extends TestCase
{
    use RefreshDatabase;

    protected VideoStreamService $streams;

    protected User $agent;

    protected User $staff;

    protected User $admin;

    protected Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->app->bind(VideoProvider::class, FakeVideo::class);
        $this->travelTo('2027-03-01 12:00');
        $this->seed(ReferenceDataSeeder::class);
        $this->streams = app(VideoStreamService::class);
        $this->agent = User::factory()->role(Role::FederationAgent)->create();
        $this->staff = User::factory()->role(Role::TechnicalStaff)->create();
        $this->admin = User::factory()->role(Role::Administrator)->create();
        $this->event = $this->competition();
        $this->staff->roleAssignments()->create(['role' => 'technical_staff', 'scope_type' => 'event', 'scope_id' => $this->event->id]);
        $this->travelTo('2027-03-13 09:00');
    }

    protected function competition(): Event
    {
        $events = app(EventService::class);

        return $events->publish($this->agent, $events->create($this->agent, [
            'type' => 'competition', 'title' => 'Championnat national', 'region_id' => Region::firstWhere('code', 'CEN')->id, 'city' => 'Yaoundé',
            'starts_on' => '2027-03-14', 'ends_on' => '2027-03-14', 'entry_deadline' => '2027-03-05',
            'categories' => WeightCategory::where(['sex' => 'M', 'limit_kg' => 73])->whereRelation('ageCategory', 'name', 'Seniors')->pluck('id')->all(),
        ]));
    }

    protected function receive(VideoStream $stream, bool $receiving = true): void
    {
        $this->streams->signal($stream->provider, $stream->provider_reference, $receiving);
    }

    protected function refused(callable $action): bool
    {
        try {
            $action();
        } catch (ValidationException $e) {
            return array_key_exists('stream', $e->errors());
        }

        return false;
    }

    /** Quatre athlètes tirés, le jour de la compétition. @return Collection<int, Contest> les combats du tatami 1 */
    protected function contests(): Collection
    {
        $club = Club::factory()->create();
        $category = $this->event->categories()->where('is_over', false)->first()->id;
        foreach (range(1, 4) as $n) {
            $entry = (new Entry)->forceFill([
                'event_id' => $this->event->id, 'event_category_id' => $category, 'club_id' => $club->id, 'function' => 'athlete', 'video_consented_at' => now(), 'status' => EntryStatus::Validated,
                'athlete_id' => Athlete::factory()->create(['club_id' => $club->id, 'sex' => 'M', 'last_name' => 'Judoka', 'first_name' => "N$n"])->id,
            ]);
            $entry->save();
            (new WeighIn)->forceFill(['entry_id' => $entry->id, 'event_category_id' => $category, 'weighed_by_id' => $this->agent->id, 'weight_kg' => 72, 'decision' => 'compliant'])->save();
        }
        [$draws, $schedule] = [app(DrawService::class), app(ScheduleService::class)];
        $draws->publish($this->agent, $draws->generate($this->agent, $this->event, $category));
        $schedule->plan($this->staff, $this->event);
        $this->event->refresh();
        $this->travelTo('2027-03-14 08:00');

        return $schedule->contests($this->event)->where('tatami', 1)->orderBy('running_order')->get();
    }
}
