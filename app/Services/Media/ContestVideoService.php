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
use App\Notifications\Phrase;
use App\Services\Competition\DeskService;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Une vidéo par combat (VID-05 à VID-07, VID-10), découpée dans l'enregistrement de son tatami aux heures du pupitre.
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

    public function __construct(private AccessService $access, private AuditLogger $audit, private DeskService $desk) {}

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
            'ready' => ContestVideo::whereNull('withdrawn_at')->whereRelation('contest.draw', 'event_id', $event->id)->count(),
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
        return $this->search($filters)->whereNull('withdrawn_at');
    }

    /** Vidéos retirées, pour la fédération. @param array{athlete?: ?string, event?: ?string, category?: ?string, q?: ?string} $filters @return Builder<ContestVideo> */
    public function withdrawn(User $actor, array $filters = []): Builder
    {
        $this->authorizeWithdrawal($actor);

        return $this->search($filters)->whereNotNull('withdrawn_at')->with('withdrawnBy');
    }

    /** Retire la vidéo de toutes les pages publiques, tout de suite, même si le service vidéo ne répond pas. */
    public function withdraw(User $actor, ContestVideo $video, ?string $reason): void
    {
        $this->authorizeWithdrawal($actor);
        ['reason' => $reason] = Validator::make(['reason' => trim((string) $reason)], ['reason' => ['required', 'string', 'min:3', 'max:500']], [], ['reason' => __('motif')])->validate();

        DB::transaction(function () use ($actor, $video, $reason) {
            $video = ContestVideo::lockForUpdate()->findOrFail($video->id);

            if ($video->withdrawn_at === null) {
                $video->forceFill(['withdrawn_at' => now(), 'withdrawn_by_id' => $actor->id, 'withdrawal_reason' => $reason])->save();
                $this->audit->record('video.retrait', $actor, $video->contest->draw->event, [...self::details($video), 'raison' => $reason]);
            }
        });
        $this->removeClips();
    }

    /**
     * Retrait fait par erreur : l'extrait est découpé de nouveau aux mêmes heures.
     *
     * @return bool faux si la vidéo, ajoutée à la main puis effacée, doit être envoyée de nouveau
     */
    public function restore(User $actor, ContestVideo $video): bool
    {
        $this->authorizeWithdrawal($actor);

        return DB::transaction(function () use ($actor, $video): bool {
            $video = ContestVideo::with('recording')->lockForUpdate()->findOrFail($video->id);

            if ($video->withdrawn_at === null) {
                return true;
            }

            if ($video->isLost()) {
                $video->delete();
                $this->audit->record('video.nouvel_ajout', $actor, $video->contest->draw->event, self::details($video));

                return false;
            }

            if ($video->clip_removed_at !== null) {
                try {
                    $clip = app(VideoProvider::class)->clip($video->recording, $video->starts_at, $video->ends_at);
                } catch (Throwable $e) {
                    report($e);
                    throw ValidationException::withMessages(['video' => __('Le service vidéo ne répond pas. Réessayez dans quelques minutes.')]);
                }
                $video->forceFill(['provider_reference' => $clip->reference, 'playback_url' => $clip->playbackUrl]);
            }

            $video->forceFill(['withdrawn_at' => null, 'withdrawn_by_id' => null, 'withdrawal_reason' => null, 'clip_removed_at' => null])->save();
            $this->audit->record('video.retablissement', $actor, $video->contest->draw->event, self::details($video));

            return true;
        });
    }

    /** Efface chez le service vidéo les extraits retirés. Un échec est réessayé par le planificateur. */
    public function removeClips(): void
    {
        foreach (ContestVideo::whereNotNull('withdrawn_at')->whereNull('clip_removed_at')->pluck('id') as $id) {
            try {
                DB::transaction(function () use ($id) {
                    // Une vidéo remise en ligne entre-temps garde son extrait.
                    $video = ContestVideo::whereNotNull('withdrawn_at')->whereNull('clip_removed_at')->lockForUpdate()->find($id);

                    if ($video) {
                        app(VideoProvider::class)->removeClip($video->provider_reference);
                        $video->forceFill(['clip_removed_at' => now()])->save();
                    }
                });
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /** @param array{athlete?: ?string, event?: ?string, category?: ?string, q?: ?string} $filters @return Builder<ContestVideo> */
    private function search(array $filters): Builder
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

    /** Leurs compétitions, la plus récente d'abord. @param Builder<ContestVideo> $videos @return Collection<int, Event> */
    public function events(Builder $videos): Collection
    {
        return Event::whereIn('id', Draw::whereIn('id', Contest::whereIn('id', $videos->clone()->reorder()->select('contest_id'))->select('draw_id'))->select('event_id'))
            ->orderByDesc('starts_on')->orderBy('title')->get()->toBase();
    }

    /** Les athlètes de ces combats. @param Builder<ContestVideo> $videos @return Builder<Athlete> */
    public function athletes(Builder $videos): Builder
    {
        $contests = Contest::whereIn('id', $videos->clone()->reorder()->select('contest_id'));

        return Athlete::whereIn('id', Entry::where(fn (Builder $query) => $query->whereIn('id', $contests->clone()->select('white_entry_id'))
            ->orWhereIn('id', $contests->clone()->select('blue_entry_id')))->select('athlete_id'));
    }

    public function exist(Event $event): bool
    {
        return $this->published(['event' => $event->id])->exists();
    }

    /** Combats validés et filmés, sans vidéo. @return Collection<int, array{contest: Contest, recording: VideoRecording, from: CarbonImmutable, to: CarbonImmutable}> */
    private function pending(?Event $event): Collection
    {
        return VideoRecording::where('provider', config('services.video.provider'))->where('started_at', '>=', now()->subDays(self::RETRY_DAYS))->when($event, fn (Builder $query) => $query->where('event_id', $event->id))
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

    /** Le combat, pour le journal. @return array<string, mixed> */
    public static function details(ContestVideo $video): array
    {
        $contest = $video->contest;

        return ['categorie' => Phrase::french(fn (): string => $contest->draw->category->label), 'combat' => $contest->number, 'blanc' => $contest->white->person_name, 'bleu' => $contest->blue->person_name];
    }

    private function authorizeWithdrawal(User $actor): void
    {
        throw_unless($this->access->canWithdrawVideos($actor), AuthorizationException::class, __('Seule la fédération retire une vidéo.'));
    }

    private function authorize(User $actor, Event $event): void
    {
        throw_unless($this->access->canBroadcast($actor, $event->id), AuthorizationException::class, __('Vous n\'êtes pas désigné pour gérer le direct de cet événement.'));
    }
}
