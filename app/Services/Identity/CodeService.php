<?php

namespace App\Services\Identity;

use App\Enums\CodePurpose;
use App\Models\User;
use App\Models\VerificationCode;
use App\Notifications\SecurityCodeNotification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class CodeService
{
    public const TTL_MINUTES = 15;

    private const MAX_ATTEMPTS = 5;

    /** Envoie un code à 6 chiffres. Renvoie null si trop de codes ont déjà été envoyés. */
    public function send(User $user, CodePurpose $purpose): ?VerificationCode
    {
        [$short, $daily] = $this->limiterKeys($user, $purpose);

        if (RateLimiter::tooManyAttempts($short, 3) || RateLimiter::tooManyAttempts($daily, 10)) {
            return null;
        }

        RateLimiter::hit($short, 15 * 60);
        RateLimiter::hit($daily, 24 * 3600);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $challenge = VerificationCode::create([
            'user_id' => $user->id,
            'purpose' => $purpose,
            'code_hash' => $this->hash($code),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);

        DevMailbox::putCode($challenge->id, $code);
        $user->notify(new SecurityCodeNotification($challenge->id, $code, $purpose));

        return $challenge;
    }

    /** Vérifie et consomme le code ; un code ne sert qu'une fois. */
    public function consume(string $challengeId, CodePurpose $purpose, #[SensitiveParameter] string $code): User
    {
        $usable = fn () => VerificationCode::whereKey($challengeId)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now());

        // L'essai est compté avant la comparaison, pour résister aux requêtes simultanées.
        $counted = $usable()->where('attempts', '<', self::MAX_ATTEMPTS)->increment('attempts');
        $challenge = $counted ? VerificationCode::with('user')->find($challengeId) : null;

        if (! $challenge
            || ! hash_equals($challenge->code_hash, $this->hash($code))
            || ! $challenge->user->isActive()
            || ! $usable()->update(['consumed_at' => now()])) {
            throw ValidationException::withMessages(['code' => __('Ce code est incorrect ou a expiré.')]);
        }

        array_map(RateLimiter::clear(...), $this->limiterKeys($challenge->user, $purpose));

        return $challenge->user;
    }

    private function hash(#[SensitiveParameter] string $code): string
    {
        return hash_hmac('sha256', $code, config('app.key'));
    }

    /** @return array{string, string} */
    private function limiterKeys(User $user, CodePurpose $purpose): array
    {
        return ["code:{$purpose->value}:{$user->id}", "code-jour:{$purpose->value}:{$user->id}"];
    }
}
