<?php

namespace App\Services\Identity;

use App\Enums\CodePurpose;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class PasswordService
{
    public function __construct(
        private AuthService $auth,
        private CodeService $codes,
        private SessionService $sessions,
        private AuditLogger $audit,
    ) {}

    public static function rule(): Password
    {
        return Password::min(10)->max(72)->letters()->numbers();
    }

    /** Renvoie toujours un identifiant, pour ne pas révéler si le compte existe. */
    public function requestReset(string $login, string $ip): string
    {
        $key = "oubli-ip:{$ip}";

        if (RateLimiter::tooManyAttempts($key, 20)) {
            throw ValidationException::withMessages(['login' => __('Trop de demandes. Réessayez plus tard.')])->status(429);
        }
        RateLimiter::hit($key, 3600);

        $user = $this->auth->findByLogin($login);
        $challenge = $user?->isActive() ? $this->codes->send($user, CodePurpose::PasswordReset) : null;

        return $challenge->id ?? Str::lower((string) Str::ulid());
    }

    public function reset(string $challengeId, #[SensitiveParameter] string $code, #[SensitiveParameter] string $password): User
    {
        // Avant de consommer le code : un mot de passe trop faible ne doit pas le gaspiller.
        Validator::make(['password' => $password], ['password' => ['required', self::rule()]])->validate();

        $user = $this->codes->consume($challengeId, CodePurpose::PasswordReset, $code);

        DB::transaction(function () use ($user, $password) {
            $this->store($user, $password);
            $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save();
            $this->sessions->revokeAll($user);
            $this->audit->record('compte.mot_de_passe_reinitialise', $user, $user);
        });
        $this->auth->recordLogin($user);

        return $user;
    }

    public function change(User $user, #[SensitiveParameter] string $current, #[SensitiveParameter] string $password, string $sessionId): void
    {
        $key = "mdp:{$user->id}";

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['current_password' => __('Trop de tentatives. Réessayez plus tard.')])->status(429);
        }

        if (! Hash::check($current, $user->password)) {
            RateLimiter::hit($key, 900);

            throw ValidationException::withMessages(['current_password' => __('Le mot de passe actuel est incorrect.')]);
        }

        Validator::make(['password' => $password], ['password' => ['required', self::rule()]])->validate();

        DB::transaction(function () use ($user, $password, $sessionId) {
            $this->store($user, $password);
            $this->sessions->revokeAll($user, exceptSessionId: $sessionId);
            $this->audit->record('compte.mot_de_passe_change', $user, $user);
        });
    }

    public function store(User $user, #[SensitiveParameter] string $password): void
    {
        $user->forceFill(['password' => $password, 'password_changed_at' => now()])->save();
    }
}
