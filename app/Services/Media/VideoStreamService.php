<?php

namespace App\Services\Media;

use App\Contracts\VideoProvider;
use App\Models\Event;
use App\Models\User;
use App\Models\VideoRecording;
use App\Models\VideoStream;
use App\Services\Competition\DeskService;
use App\Services\Competition\DrawService;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Direct vidéo d'une compétition (VID-01 à VID-03) : une caméra par tatami, envoyée au service vidéo sans passer par la salle. */
class VideoStreamService
{
    /** Au-delà, ce n'est plus un direct. */
    public const MAX_DELAY = 60;

    public function __construct(private AccessService $access, private AuditLogger $audit, private DeskService $desk) {}

    /** Prépare le direct d'un tatami. Déjà prêt, il garde sa clé : la caméra réglée continue de marcher. */
    public function open(User $actor, Event $event, int $tatami): VideoStream
    {
        $this->authorize($actor, $event);

        return DB::transaction(function () use ($actor, $event, $tatami) {
            $event = Event::lockForUpdate()->findOrFail($event->id);

            if (! DrawService::isOpen($event)) {
                $this->refuse(__('Le direct se prépare pour une compétition publiée, ni annulée ni terminée.'));
            }

            if ($tatami < 1 || $tatami > $this->desk->tatamis($event)) {
                $this->refuse(__('Ce tatami n\'existe pas dans cette compétition.'));
            }

            $provider = app(VideoProvider::class);

            if ($known = VideoStream::where(['event_id' => $event->id, 'tatami' => $tatami])->first()) {
                if ($known->provider === $provider->name()) {
                    return $known;
                }

                // Préparé avec un ancien service vidéo.
                $known->delete();
            }

            $access = $provider->open($event, $tatami);
            $stream = (new VideoStream)->forceFill([
                'event_id' => $event->id, 'tatami' => $tatami, 'provider' => $provider->name(), 'provider_reference' => $access->reference,
                'rtmp_url' => $access->rtmpUrl, 'stream_key' => $access->key, 'srt_url' => $access->srtUrl, 'playback_url' => $access->playbackUrl,
            ]);
            $stream->save();
            $stream->refresh();
            $this->audit->record('direct.prepare', $actor, $event, ['tatami' => $tatami]);

            return $stream;
        });
    }

    /** Le score attend l'image : le staff compte les secondes entre un geste sur le tatami et son arrivée à l'écran (VID-04). */
    public function setDelay(User $actor, VideoStream $stream, mixed $seconds): void
    {
        $this->authorize($actor, $stream->event);
        ['delay' => $seconds] = Validator::make(['delay' => $seconds], ['delay' => ['required', 'integer', 'between:0,'.self::MAX_DELAY]], [], ['delay' => __('retard de l\'image')])->validate();
        $stream->forceFill(['delay_seconds' => (int) $seconds])->save();
    }

    /** Arrête le direct, même après la compétition. Le préparer de nouveau donne une autre clé. */
    public function close(User $actor, VideoStream $stream): void
    {
        $this->authorize($actor, $stream->event);

        DB::transaction(function () use ($actor, $stream) {
            $stream = VideoStream::lockForUpdate()->find($stream->id);

            if ($stream === null) {
                return;
            }

            $this->endRecording($stream);
            $stream->delete();
            $this->audit->record('direct.arret', $actor, $stream->event, ['tatami' => $stream->tatami]);
            if ($stream->provider === app(VideoProvider::class)->name()) {
                app(VideoProvider::class)->close($stream->provider_reference);
            }
        });
    }

    /** Le service vidéo signale que l'image de la caméra arrive, ou n'arrive plus. Il enregistre tout ce qu'il reçoit (VID-05). */
    public function signal(string $provider, string $reference, bool $receiving): void
    {
        DB::transaction(function () use ($provider, $reference, $receiving) {
            $stream = VideoStream::where(['provider' => $provider, 'provider_reference' => $reference])->lockForUpdate()->first();

            // Un signal répété ne change pas l'heure de début.
            if ($stream === null || $receiving === ($stream->live_since !== null)) {
                return;
            }

            $stream->forceFill(['live_since' => $receiving ? now() : null])->save();
            $receiving ? (new VideoRecording)->forceFill([
                'event_id' => $stream->event_id, 'tatami' => $stream->tatami, 'provider' => $provider, 'provider_reference' => $reference, 'started_at' => now(),
            ])->save() : $this->endRecording($stream);
        });
    }

    /** La clé d'une caméra, pour une compétition encore ouverte. */
    public function accepts(string $reference, string $user, string $password): bool
    {
        $provider = app(VideoProvider::class);
        $stream = VideoStream::with('event')->firstWhere(['provider' => $provider->name(), 'provider_reference' => $reference]);

        return $stream !== null && DrawService::isOpen($stream->event) && $provider->accepts($stream, $user, $password);
    }

    /** Rattrape un signal perdu, si Laravel ou le serveur vidéo a redémarré. @return bool faux si le serveur vidéo ne répond pas */
    public function refresh(): bool
    {
        try {
            $provider = app(VideoProvider::class);
            $receiving = $provider->receiving();
        } catch (ConnectionException|RequestException) {
            return false;
        }

        foreach (VideoStream::where('provider', $provider->name())->get() as $stream) {
            if (in_array($stream->provider_reference, $receiving, true) !== ($stream->live_since !== null)) {
                $this->signal($stream->provider, $stream->provider_reference, $stream->live_since === null);
            }
        }

        return true;
    }

    /** Les directs préparés, pour le staff. @return Collection<int, VideoStream> par tatami */
    public function of(User $actor, Event $event): Collection
    {
        $this->authorize($actor, $event);

        return VideoStream::where('event_id', $event->id)->orderBy('tatami')->get()->keyBy('tatami');
    }

    /** Ce que le public peut regarder maintenant. @return Collection<int, VideoStream> par tatami */
    public function live(Event $event): Collection
    {
        return DrawService::isOpen($event)
            ? VideoStream::where('event_id', $event->id)->whereNotNull('live_since')->orderBy('tatami')->get()->keyBy('tatami')
            : new Collection;
    }

    private function endRecording(VideoStream $stream): void
    {
        VideoRecording::where(['provider' => $stream->provider, 'provider_reference' => $stream->provider_reference])->whereNull('ended_at')->update(['ended_at' => now()]);
    }

    private function authorize(User $actor, Event $event): void
    {
        throw_unless($this->access->canBroadcast($actor, $event->id), AuthorizationException::class, __('Vous n\'êtes pas désigné pour gérer le direct de cet événement.'));
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['stream' => $message]);
    }
}
