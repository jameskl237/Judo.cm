<?php

namespace App\Services\Media;

use App\Contracts\VideoProvider;
use App\Models\Event;
use App\Models\VideoRecording;
use App\Models\VideoStream;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** Serveur vidéo MediaMTX (compose.yaml, mediamtx.yml). Son API et ses extraits ne répondent qu'à ce serveur. */
class MediaServer implements VideoProvider
{
    private const USER = 'camera';

    /** L'adresse du serveur change d'une salle à l'autre : elle se met à l'affichage. */
    private const HOST = '{host}';

    private const HLS = '{hls}';

    public function name(): string
    {
        return 'mediamtx';
    }

    public function open(Event $event, int $tatami): StreamAccess
    {
        [$path, $secret] = [Str::lower(Str::random(16)), Str::random(32)];

        return new StreamAccess(
            $path, 'rtmp://'.self::HOST.':1935', $path.'?user='.self::USER."&pass={$secret}",
            'srt://'.self::HOST.":8890?streamid=publish:{$path}:".self::USER.":{$secret}&pkt_size=1316", self::HLS."/{$path}/index.m3u8",
        );
    }

    public function close(string $reference): void
    {
        $path = $this->api()->get("paths/get/{$reference}");

        if ($path->notFound() || ! $source = $path->throw()->json('source')) {
            return;
        }

        $kind = ['rtmpConn' => 'rtmpconns', 'srtConn' => 'srtconns', 'webRTCSession' => 'webrtcsessions'][$source['type']] ?? throw new RuntimeException("Caméra inconnue : {$source['type']}");
        $kicked = $this->api()->post("{$kind}/kick/{$source['id']}");
        // Partie entre les deux demandes.
        $kicked->notFound() || $kicked->throw();
    }

    public function receiving(): array
    {
        return $this->api()->get('paths/list', ['itemsPerPage' => 1000])->throw()->collect('items')->where('online', true)->pluck('name')->values()->all();
    }

    public function accepts(VideoStream $stream, string $user, string $password): bool
    {
        return hash_equals($stream->stream_key, "{$stream->provider_reference}?user={$user}&pass={$password}");
    }

    public function browserCamera(VideoStream $stream): array
    {
        parse_str(Str::after($stream->stream_key, '?'), $access);

        return ['url' => self::web('webrtc', 8889)."/{$stream->provider_reference}/whip", 'authorization' => 'Basic '.base64_encode("{$access['user']}:{$access['pass']}")];
    }

    public function address(string $stored): string
    {
        return strtr($stored, [self::HOST => self::host(), self::HLS => self::web('hls', 8888)]);
    }

    public function clip(VideoRecording $recording, CarbonImmutable $from, CarbonImmutable $to): VideoClip
    {
        $path = tempnam(sys_get_temp_dir(), 'clip');

        try {
            Http::baseUrl(config('services.video.playback_url'))->connectTimeout(3)->timeout(120)->sink($path)->get('/get', [
                'path' => $recording->provider_reference, 'start' => $from->format('Y-m-d\TH:i:s.vP'), 'duration' => $from->diffInMilliseconds($to) / 1000, 'format' => 'mp4',
            ])->throw();
            clearstatcache(true, $path);

            return filesize($path) > 0 ? $this->store($path, 'mp4') : throw new RuntimeException('Extrait vide.');
        } finally {
            @unlink($path);
        }
    }

    public function store(string $path, string $extension): VideoClip
    {
        $name = Str::lower((string) Str::ulid()).'.'.$extension;
        Storage::disk('public')->putFileAs('videos', new File($path), $name) ?: throw new RuntimeException('Vidéo non enregistrée.');

        return new VideoClip("videos/{$name}", "/videos/fichiers/{$name}");
    }

    public function removeClip(string $reference): void
    {
        Storage::disk('public')->delete($reference);
    }

    private function api(): PendingRequest
    {
        return Http::baseUrl(config('services.video.api_url').'/v3')->connectTimeout(2)->timeout(5);
    }

    /** En HTTPS, le serveur web relaie /hls et /webrtc : un navigateur refuse une image en HTTP dans une page en HTTPS. */
    private static function web(string $name, int $port): string
    {
        return rtrim((string) config("services.video.{$name}_url"), '/')
            ?: (request()->isSecure() ? request()->getSchemeAndHttpHost()."/{$name}" : 'http://'.request()->getHost().":{$port}");
    }

    /** Une caméra ne peut pas joindre « localhost » : on lui donne l'adresse de cet ordinateur sur le réseau. */
    private static function host(): string
    {
        if ($host = config('services.video.host')) {
            return $host;
        }

        if (! in_array($host = request()->getHost(), ['localhost', '127.0.0.1'], true)) {
            return $host;
        }

        // Aucun paquet ne part : le système choisit seulement l'adresse de départ.
        $socket = @stream_socket_client('udp://192.0.2.1:9');

        return $socket ? Str::beforeLast((string) stream_socket_get_name($socket, false), ':') : $host;
    }
}
