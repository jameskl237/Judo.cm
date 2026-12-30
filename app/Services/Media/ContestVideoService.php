<?php

namespace App\Services\Media;

use App\Contracts\VideoProvider;
use App\Enums\ContestActionType;
use App\Enums\ContestState;
use App\Enums\EventStatus;
use App\Models\Athlete;
use App\Models\Contest;
use App\Models\ContestVideo;
use App\Models\Draw;
use App\Models\Entry;
use App\Models\Event;
use App\Models\User;
use App\Models\VideoRecording;
use App\Services\Competition\DeskService;
use App\Services\Identity\AccessService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Une vidéo par combat (VID-05 à VID-07), découpée dans l'enregistrement de son tatami aux heures du pupitre.
 * Le planificateur découpe ; relancer ne découpe rien deux fois, et rattrape un arrêt du serveur.
 */
class ContestVideoService
{
    /** Secondes gardées autour du combat : le salut avant, l'annonce du vainqueur après. */
    private const BEFORE = 5;

    private const AFTER = 10;

    /** Jours pendant lesquels un découpage manqué est réessayé. */
    private const RETRY_DAYS = 7;

    private const RELATIONS = ['contest.draw.event', 'contest.draw.category', 'contest.white.athlete', 'contest.white.club.region', 'contest.blue.athlete', 'contest.blue.club.region'];

    public function __construct(private AccessService $access, private DeskService $desk) {}

    /** @return int nombre de vidéos découpées */
    public function cutPending(?Event $event = null): int
    {
        $cut = 0;

        foreach ($this->pending($event) as ['contest' => $contest, 'recording' => $recording, 'from' => $from, 'to' => $to]) {
            try {
                $cut += (int) $this->cut($contest, $recording, $from, $to);
            } catch (Throwable $e) {
                // Un refus du service vidéo ne prive pas les autres combats de leur vidéo ; celui-ci sera réessayé.
                report($e);
            }
        }

        return $cut;
    }

    /** Le staff n'attend pas le planificateur. */
    public function cutNow(User $actor, Event $event): int
    {
        $this->authorize($actor, $event);

        return $this->cutPending($event);
    }

    /** @return array{ready: int, waiting: int} */
    public function progress(User $actor, Event $event): array
    {
        $this->authorize($actor, $event);

        return [
            'ready' => ContestVideo::whereRelation('contest.draw', 'event_id', $event->id)->count(),
            'waiting' => $this->pending($event)->count(),
        ];
    }

    /**
     * Vidéos publiques, de la plus récente à la plus ancienne.
     *
     * @param  array{athlete?: ?string, event?: ?string, category?: ?string, q?: ?string}  $filters
     * @return Builder<ContestVideo>
     */
    public function published(array $filters = []): Builder
    {
        $contests = Contest::whereIn('draw_id', Draw::published()->whereRelation('event', 'status', EventStatus::Published)
            ->when($filters['event'] ?? null, fn (Builder $query, string $id) => $query->where('event_id', $id))
            ->when($filters['category'] ?? null, fn (Builder $query, string $id) => $query->where('event_category_id', $id))->select('id'));

        foreach ([
            isset($filters['athlete']) ? Entry::where('athlete_id', $filters['athlete']) : null,
            trim($filters['q'] ?? '') !== '' ? Entry::whereIn('athlete_id', Athlete::search($filters['q'])->select('id')) : null,
        ] as $entries) {
            if ($entries) {
                $contests->where(fn (Builder $query) => $query->whereIn('white_entry_id', $entries->clone()->select('id'))->orWhereIn('blue_entry_id', $entries->clone()->select('id')));
            }
        }

        return ContestVideo::with(self::RELATIONS)->whereIn('contest_id', $contests->select('id'))->latest('starts_at')->latest('id');
    }

    /** Compétitions qui ont des vidéos, la plus récente d'abord. @return Collection<int, Event> */
    public function events(): Collection
    {
        return Event::whereIn('id', Draw::whereIn('id', Contest::whereIn('id', $this->published()->reorder()->select('contest_id'))->select('draw_id'))->select('event_id'))
            ->orderByDesc('starts_on')->orderBy('title')->get()->toBase();
    }

    public function exist(Event $event): bool
    {
        return $this->published(['event' => $event->id])->exists();
    }

    /** Combats validés et filmés, sans vidéo. @return Collection<int, array{contest: Contest, recording: VideoRecording, from: CarbonImmutable, to: CarbonImmutable}> */
    private function pending(?Event $event): Collection
    {
        return VideoRecording::where('started_at', '>=', now()->subDays(self::RETRY_DAYS))->when($event, fn (Builder $query) => $query->where('event_id', $event->id))
            ->orderBy('started_at')->get()->toBase()->groupBy(fn (VideoRecording $recording): string => "{$recording->event_id} {$recording->tatami}")
            ->flatMap(fn (Collection $recordings): Collection => Contest::doesntHave('video')->with('draw.event', 'draw.category')
                ->where(['tatami' => $recordings->first()->tatami, 'state' => ContestState::Finished])->whereRelation('draw', 'event_id', $recordings->first()->event_id)
                // La fin de l'extrait doit être passée.
                ->where('finished_at', '>=', $recordings->first()->started_at)->where('finished_at', '<=', now()->subSeconds(self::AFTER))
                ->whereRelation('actions', 'type', ContestActionType::Hajime)->orderBy('finished_at')->get()->toBase()
                ->map(fn (Contest $contest): ?array => $this->extract($contest, $recordings))->filter())->values();
    }

    /**
     * Le combat dans l'enregistrement qui en montre le plus, si la caméra a été coupée. Null s'il n'a pas été filmé.
     *
     * @param  Collection<int, VideoRecording>  $recordings
     * @return array{contest: Contest, recording: VideoRecording, from: CarbonImmutable, to: CarbonImmutable}|null
     */
    private function extract(Contest $contest, Collection $recordings): ?array
    {
        if (! $played = $this->desk->played($contest)) {
            return null;
        }

        $shown = fn (VideoRecording $recording, int $before = 0, int $after = 0): array => [
            'from' => $recording->started_at->max($played['from']->subSeconds($before)),
            'to' => ($recording->ended_at ?? CarbonImmutable::now())->min($played['to']->addSeconds($after)),
        ];
        $length = fn (VideoRecording $recording): float => $shown($recording)['from']->diffInMilliseconds($shown($recording)['to']);
        $best = $recordings->sortByDesc($length)->first();

        return $length($best) > 0 ? ['contest' => $contest, 'recording' => $best, ...$shown($best, self::BEFORE, self::AFTER)] : null;
    }

    private function cut(Contest $contest, VideoRecording $recording, CarbonImmutable $from, CarbonImmutable $to): bool
    {
        return DB::transaction(function () use ($contest, $recording, $from, $to): bool {
            // Le staff et le planificateur peuvent découper en même temps ; le résultat a pu être rouvert.
            $contest = Contest::lockForUpdate()->findOrFail($contest->id);

            if ($contest->state !== ContestState::Finished || $contest->video()->exists()) {
                return false;
            }

            $provider = app(VideoProvider::class);
            $clip = $provider->clip($recording, $from, $to);

            return (new ContestVideo)->forceFill([
                'contest_id' => $contest->id, 'video_recording_id' => $recording->id, 'provider' => $provider->name(), 'provider_reference' => $clip->reference,
                'playback_url' => $clip->playbackUrl, 'starts_at' => $from, 'ends_at' => $to,
            ])->save();
        });
    }

    private function authorize(User $actor, Event $event): void
    {
        throw_unless($this->access->canBroadcast($actor, $event->id), AuthorizationException::class, __('Vous n\'êtes pas désigné pour gérer le direct de cet événement.'));
    }
}
