<?php

namespace App\Services\Identity;

use App\Enums\AccountStatus;
use App\Enums\CodePurpose;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class AuthService
{
    private static ?string $dummyHash = null;

    public function __construct(
        private CodeService $codes,
        private SessionService $sessions,
        private AuditLogger $audit,
    ) {}

    public function findByLogin(string $login): ?User
    {
        $login = trim($login);

        if (str_contains($login, '@')) {
            return User::where('email', Str::lower($login))->first();
        }

        $phone = PhoneNumber::normalize($login);

        return $phone ? User::where('phone', $phone)->first() : null;
    }

    public function login(
        string $login,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $deviceToken,
        string $ip,
    ): LoginResult {
        $user = $this->findByLogin($login);
        $account = $user->id ?? hash('sha256', Str::lower(trim($login)));
        $limits = ["login:{$account}:{$ip}" => [5, 60], "login:{$account}" => [30, 3600], "login-ip:{$ip}" => [60, 60]];

        foreach ($limits as $key => [$max, $seconds]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw ValidationException::withMessages([
                    'login' => __('Trop de tentatives. Réessayez dans :availablein secondes.', ['availablein' => RateLimiter::availableIn($key)]),
                ])->status(429);
            }
        }

        // Même durée de calcul que le compte existe ou non.
        $hash = $user?->password ?? self::$dummyHash ??= Hash::make(Str::random(32));
        $valid = Hash::check($password, $hash) && $user?->password !== null;

        if (! $valid) {
            foreach ($limits as $key => [, $seconds]) {
                RateLimiter::hit($key, $seconds);
            }
            $this->audit->record('auth.echec', subject: $user);

            throw ValidationException::withMessages(['login' => __('Identifiant ou mot de passe incorrect.')]);
        }

        RateLimiter::clear("login:{$account}:{$ip}");
        RateLimiter::clear("login:{$account}");

        if ($user->status !== AccountStatus::Active) {
            throw ValidationException::withMessages(['login' => __('Ce compte n\'est pas actif. Contactez la fédération.')]);
        }

        $needsCode = $user->email_verified_at === null
            || ($user->requiresTwoFactor() && ! $this->sessions->isTrusted($user, $deviceToken));

        if ($needsCode) {
            return new LoginResult($user, $this->sendLoginCode($user));
        }

        $this->recordLogin($user);

        return new LoginResult($user);
    }

    public function sendLoginCode(User $user): string
    {
        return $this->codes->send($user, CodePurpose::Login)->id
            ?? throw ValidationException::withMessages([
                'login' => __('Trop de codes demandés. Utilisez le dernier code reçu ou réessayez plus tard.'),
            ])->status(429);
    }

    public function verifyLoginCode(string $challengeId, #[SensitiveParameter] string $code): User
    {
        $user = $this->codes->consume($challengeId, CodePurpose::Login, $code);
        $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save();
        $this->recordLogin($user);

        return $user;
    }

    public function recordLogin(User $user): void
    {
        $user->forceFill(['last_login_at' => now()])->save();
        $this->audit->record('auth.connexion', $user, $user);
    }
}
