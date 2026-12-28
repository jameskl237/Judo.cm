<?php

namespace App\Services\Identity;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use SensitiveParameter;

/**
 * Poste de développement seulement : garde le dernier code et le dernier lien d'invitation
 * pour les afficher à l'écran, faute de vrais e-mails. Muet dans tout autre environnement.
 */
class DevMailbox
{
    public static function putCode(string $challengeId, #[SensitiveParameter] string $code): void
    {
        self::put("dev-code:$challengeId", $code, CodeService::TTL_MINUTES);
    }

    public static function code(?string $challengeId): ?string
    {
        return self::get("dev-code:$challengeId");
    }

    public static function putInvitation(User $user, #[SensitiveParameter] string $url): void
    {
        self::put("dev-invitation:{$user->id}", $url, AccountService::INVITATION_HOURS * 60);
    }

    public static function invitation(User $user): ?string
    {
        return self::get("dev-invitation:{$user->id}");
    }

    private static function put(string $key, #[SensitiveParameter] string $value, int $minutes): void
    {
        if (app()->environment('local')) {
            Cache::put($key, $value, now()->addMinutes($minutes));
        }
    }

    private static function get(string $key): ?string
    {
        return app()->environment('local') ? Cache::get($key) : null;
    }
}
