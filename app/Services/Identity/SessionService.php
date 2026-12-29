<?php

namespace App\Services\Identity;

use App\Models\TrustedDevice;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\NewAccessToken;
use SensitiveParameter;

/** Sessions web, jetons mobiles et appareils reconnus. */
class SessionService
{
    public const DEVICE_COOKIE = 'judocm_appareil';

    private const DEVICE_DAYS = 180;

    private const TOKEN_DAYS = 30;

    public function startWeb(User $user, bool $remember, bool $trustDevice): void
    {
        Auth::guard('web')->login($user, $remember);
        session()->regenerate();

        if ($trustDevice) {
            Cookie::queue(self::DEVICE_COOKIE, $this->trustDevice($user), self::DEVICE_DAYS * 24 * 60);
        }
    }

    public function issueToken(User $user, string $deviceName): NewAccessToken
    {
        return $user->createToken($deviceName, ['*'], now()->addDays(self::TOKEN_DAYS));
    }

    public function trustDevice(User $user): string
    {
        $token = Str::random(64);
        TrustedDevice::create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(self::DEVICE_DAYS),
        ]);

        return $token;
    }

    public function isTrusted(User $user, #[SensitiveParameter] ?string $token): bool
    {
        return $token !== null && TrustedDevice::where('user_id', $user->id)
            ->where('token_hash', hash('sha256', $token))
            ->where('expires_at', '>', now())
            ->exists();
    }

    /** Déconnecte partout et oublie les appareils reconnus. */
    public function revokeAll(User $user, ?string $exceptSessionId = null): void
    {
        $user->tokens()->delete();
        TrustedDevice::where('user_id', $user->id)->delete();
        $this->webSessions($user)->when($exceptSessionId, fn ($q, $id) => $q->where('id', '!=', $id))->delete();
        $user->forceFill(['remember_token' => Str::random(60)])->save();
    }

    /** @return list<array{key: string, type: string, name: string, current: bool, last_used: ?Carbon}> */
    public function devices(User $user, string $currentSessionId): array
    {
        $web = $this->webSessions($user)->orderByDesc('last_activity')->get()->map(fn ($s) => [
            // L'identifiant de session est un secret : on n'expose que son empreinte.
            'key' => hash('sha256', $s->id),
            'type' => 'web',
            'name' => preg_match('/Mobile|Android|iPhone/', (string) $s->user_agent) ? __('Téléphone · navigateur') : __('Ordinateur · navigateur'),
            'current' => $s->id === $currentSessionId,
            'last_used' => now()->setTimestamp($s->last_activity),
        ]);
        $mobile = $user->tokens()->where('expires_at', '>', now())->latest()->get()->map(fn ($t) => [
            'key' => (string) $t->getKey(),
            'type' => 'token',
            'name' => __(':t · application', ['t' => $t->name]),
            'current' => false,
            'last_used' => $t->last_used_at,
        ]);

        return [...$web->sortByDesc('current')->values()->all(), ...$mobile->all()];
    }

    public function revokeDevice(User $user, string $type, string $key): void
    {
        if ($type === 'token') {
            $user->tokens()->whereKey($key)->delete();

            return;
        }

        $id = $this->webSessions($user)->pluck('id')->first(fn (string $id): bool => hash('sha256', $id) === $key);

        if ($id !== null) {
            $this->webSessions($user)->where('id', $id)->delete();
            // Sinon « Rester connecté » rouvrirait aussitôt une session sur cet appareil.
            $user->forceFill(['remember_token' => Str::random(60)])->save();
        }
    }

    private function webSessions(User $user): Builder
    {
        return DB::table(config('session.table'))->where('user_id', $user->id);
    }
}
