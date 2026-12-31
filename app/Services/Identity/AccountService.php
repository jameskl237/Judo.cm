<?php

namespace App\Services\Identity;

use App\Enums\AccountStatus;
use App\Enums\Role;
use App\Models\Order;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Notifications\InvitationNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class AccountService
{
    public const INVITATION_HOURS = 72;

    public function __construct(
        private AccessService $access,
        private PasswordService $passwords,
        private SessionService $sessions,
        private AuditLogger $audit,
        private PhotoStorage $photos,
    ) {}

    /**
     * Inscription libre (ADM-01) : le compte n'a que le rôle « client acheteur ».
     *
     * @param  array<string, mixed>  $input
     */
    public function register(#[SensitiveParameter] array $input, string $ip): User
    {
        if (RateLimiter::tooManyAttempts("inscription:{$ip}", 20)) {
            throw ValidationException::withMessages(['email' => __('Trop d\'inscriptions. Réessayez plus tard.')])->status(429);
        }

        $data = $this->validate($input, [
            'password' => ['required', PasswordService::rule()],
            'consent' => ['accepted'],
        ]);
        RateLimiter::hit("inscription:{$ip}", 3600);

        return DB::transaction(function () use ($data) {
            $user = new User($data);
            $user->forceFill(['consented_at' => now(), 'status' => AccountStatus::Active]);
            $this->passwords->store($user, $data['password']);
            $this->attachRole($user, Role::Buyer);
            $this->audit->record('compte.inscription', $user, $user);

            return $user;
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<string>  $roles
     */
    public function invite(User $actor, array $input, array $roles, bool $twoFactor = false): User
    {
        $this->authorize($this->access->canManageAccounts($actor));
        $data = $this->validate($input);
        $roles = $this->parseRoles($roles);
        $this->assertAssignable($actor, $roles);

        return DB::transaction(function () use ($actor, $data, $roles, $twoFactor) {
            $user = $this->createInvited($data, $roles, $twoFactor);
            $this->audit->record('compte.invitation', $actor, $user, ['roles' => array_column($roles, 'value')]);
            $this->sendInvitation($user);

            return $user;
        });
    }

    /**
     * Premier administrateur, depuis la console du serveur uniquement.
     *
     * @param  array<string, mixed>  $input
     * @return string le lien d'activation
     */
    public function bootstrapAdministrator(array $input): string
    {
        $data = $this->validate($input);

        return DB::transaction(function () use ($data) {
            $user = $this->createInvited($data, [Role::Administrator], true);
            $this->audit->record('compte.administrateur_console', null, $user);

            return $this->sendInvitation($user);
        });
    }

    /** @param list<string> $roles */
    public function updateRoles(User $actor, User $target, array $roles): void
    {
        $this->authorize($this->access->canManageAccount($actor, $target));
        $wanted = $this->parseRoles($roles);
        $current = $target->roles();
        $added = array_values(array_filter($wanted, fn (Role $r) => ! in_array($r, $current, true)));
        $removed = array_values(array_filter($current, fn (Role $r) => ! in_array($r, $wanted, true)));

        if (! $added && ! $removed) {
            return;
        }

        $this->assertAssignable($actor, [...$added, ...$removed]);

        DB::transaction(function () use ($actor, $target, $added, $removed) {
            // Les rôles conservés gardent leur périmètre.
            $target->roleAssignments()->whereIn('role', $removed)->delete();
            array_walk($added, fn (Role $role) => $this->attachRole($target, $role));
            $target->unsetRelation('roleAssignments');
            $this->audit->record('compte.roles', $actor, $target, [
                'ajoutes' => array_column($added, 'value'),
                'retires' => array_column($removed, 'value'),
            ]);
        });
    }

    /** Un club a un seul responsable et un responsable dirige un seul club. */
    public function assignClubManager(User $actor, User $target, string $clubId): void
    {
        if (! $this->access->canManageAccount($actor, $target) || $target->status === AccountStatus::Disabled) {
            throw ValidationException::withMessages(['email' => __('Vous ne pouvez pas rattacher ce compte à un club.')]);
        }

        DB::transaction(function () use ($actor, $target, $clubId) {
            User::whereKey($target->id)->lockForUpdate()->first();
            $assignments = $target->roleAssignments()->where('role', Role::ClubManager)->get();

            if ($assignments->contains('scope_id', $clubId)) {
                return;
            }

            if ($assignments->whereNotNull('scope_id')->isNotEmpty()) {
                throw ValidationException::withMessages(['email' => __('Ce compte est déjà responsable d\'un autre club.')]);
            }

            // L'ancien responsable garde son compte et son rôle, sans club rattaché.
            RoleAssignment::where('role', Role::ClubManager)->where('scope_id', $clubId)->update(['scope_id' => null]);

            if ($unattached = $assignments->first()) {
                $unattached->update(['scope_id' => $clubId]);
            } else {
                $target->roleAssignments()->create([
                    'role' => Role::ClubManager, 'scope_type' => Role::ClubManager->scopeType(), 'scope_id' => $clubId,
                ]);
            }

            $target->unsetRelation('roleAssignments');
            $this->audit->record('compte.club_rattache', $actor, $target, ['club' => $clubId]);
        });
    }

    public function disable(User $actor, User $target): void
    {
        $this->authorize($this->access->canManageAccount($actor, $target));

        DB::transaction(function () use ($actor, $target) {
            $target->forceFill([
                'status' => AccountStatus::Disabled, 'invitation_token' => null, 'invitation_expires_at' => null,
            ])->save();
            $this->sessions->revokeAll($target);
            $this->audit->record('compte.desactivation', $actor, $target);
        });
    }

    public function enable(User $actor, User $target): void
    {
        $this->authorize($this->access->canManageAccount($actor, $target));

        if ($target->password === null) {
            $this->resetAccess($actor, $target);

            return;
        }

        DB::transaction(function () use ($actor, $target) {
            $target->forceFill(['status' => AccountStatus::Active])->save();
            $this->audit->record('compte.reactivation', $actor, $target);
        });
    }

    /** Coupe tous les accès et envoie un nouveau lien d'activation. */
    public function resetAccess(User $actor, User $target): void
    {
        $this->authorize($this->access->canManageAccount($actor, $target));

        DB::transaction(function () use ($actor, $target) {
            $target->forceFill(['password' => null, 'status' => AccountStatus::Invited])->save();
            $this->sessions->revokeAll($target);
            $this->audit->record('compte.acces_reinitialise', $actor, $target);
            $this->sendInvitation($target);
        });
    }

    public function findInvitation(string $userId, #[SensitiveParameter] string $token): ?User
    {
        $user = User::whereKey($userId)
            ->where('status', AccountStatus::Invited)
            ->where('invitation_expires_at', '>', now())
            ->first();

        return $user && hash_equals((string) $user->invitation_token, hash('sha256', $token)) ? $user : null;
    }

    public function acceptInvitation(string $userId, #[SensitiveParameter] string $token, #[SensitiveParameter] string $password, bool $consent): User
    {
        Validator::make(compact('password', 'consent'), [
            'password' => ['required', PasswordService::rule()],
            'consent' => ['accepted'],
        ])->validate();

        return DB::transaction(function () use ($userId, $token, $password) {
            User::whereKey($userId)->lockForUpdate()->first();
            $user = $this->findInvitation($userId, $token)
                ?? throw ValidationException::withMessages(['password' => __('Ce lien d\'activation n\'est plus valable.')]);

            $user->forceFill([
                'status' => AccountStatus::Active,
                'email_verified_at' => now(),
                'consented_at' => $user->consented_at ?? now(),
                'last_login_at' => now(),
                'invitation_token' => null,
                'invitation_expires_at' => null,
            ]);
            $this->passwords->store($user, $password);
            $this->audit->record('compte.activation', $user, $user);

            return $user;
        });
    }

    /** @param array<string, mixed> $input */
    public function updateProfile(User $user, array $input): void
    {
        // L'e-mail est l'identifiant et reçoit les codes : il ne se change pas ici.
        $data = $this->validate(['email' => $user->email, ...$input], ignore: $user);
        $user->fill(collect($data)->except('email')->all())->save();
    }

    /** Chacun change sa propre photo ; elle figure sur ses badges (EVT-11). */
    public function updatePhoto(User $user, ?UploadedFile $photo): void
    {
        Validator::make(['photo' => $photo], ['photo' => ['required', ...PhotoStorage::RULES]])->validate();
        $this->photos->replace($user, $photo, 'users', function () use ($user) {
            $user->save();
            $this->audit->record('compte.photo', $user, $user);
        });
    }

    public function setTwoFactor(User $user, bool $enabled): void
    {
        if (! $enabled && $user->isFederal()) {
            throw ValidationException::withMessages(['two_factor' => __('Obligatoire pour les comptes fédéraux.')]);
        }

        $user->forceFill(['two_factor_email' => $enabled])->save();
        $this->audit->record('compte.double_authentification', $user, $user, ['active' => $enabled]);
    }

    /**
     * Copie des données personnelles (loi n° 2024/017).
     *
     * @return array<string, mixed>
     */
    public function exportPersonalData(User $user): array
    {
        return [
            'compte' => $user->only([
                'id', 'last_name', 'first_name', 'email', 'phone', 'position', 'locale',
                'consented_at', 'last_login_at', 'created_at',
            ]),
            'photo' => $user->photo_path !== null,
            'commandes' => Order::with('lines')->where('user_id', $user->id)->get()->map(fn (Order $order): array => [
                ...$order->only(['number', 'amount', 'status', 'note', 'created_at', 'paid_at']), 'articles' => $order->lines->map->only(['name', 'variant', 'price', 'quantity'])->all(),
            ])->all(),
            'roles' => $user->roleAssignments->map->only(['role', 'scope_type', 'scope_id', 'created_at'])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $extraRules
     * @return array<string, mixed>
     */
    private function validate(#[SensitiveParameter] array $input, array $extraRules = [], ?User $ignore = null): array
    {
        $phone = trim((string) ($input['phone'] ?? ''));
        $input['phone'] = $phone === '' ? null : (PhoneNumber::normalize($phone) ?? 'invalide');
        $input['email'] = Str::lower(trim((string) ($input['email'] ?? '')));

        return Validator::make($input, [
            'last_name' => ['required', 'string', 'max:100'],
            'first_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($ignore)],
            'phone' => ['nullable', 'starts_with:+', Rule::unique('users')->ignore($ignore)],
            'position' => ['nullable', 'string', 'max:100'],
            ...$extraRules,
        ])->validate();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<Role>  $roles
     */
    private function createInvited(array $data, array $roles, bool $twoFactor): User
    {
        $user = new User($data);
        $user->forceFill(['status' => AccountStatus::Invited, 'two_factor_email' => $twoFactor])->save();
        array_walk($roles, fn (Role $role) => $this->attachRole($user, $role));

        return $user;
    }

    private function sendInvitation(User $user): string
    {
        $token = Str::random(64);
        $user->forceFill([
            'invitation_token' => hash('sha256', $token),
            'invitation_expires_at' => now()->addHours(self::INVITATION_HOURS),
        ])->save();

        $url = route('invitation', ['user' => $user->id, 'token' => $token]);
        DevMailbox::putInvitation($user, $url);
        $user->notify(new InvitationNotification($url));

        return $url;
    }

    private function attachRole(User $user, Role $role): void
    {
        $user->roleAssignments()->create(['role' => $role, 'scope_type' => $role->scopeType()]);
    }

    /**
     * @param  list<string>  $roles
     * @return list<Role>
     */
    private function parseRoles(array $roles): array
    {
        Validator::make(['roles' => $roles], [
            'roles' => ['required', 'array'],
            'roles.*' => [Rule::enum(Role::class)],
        ])->validate();

        return array_map(Role::from(...), array_values(array_unique($roles)));
    }

    /** @param list<Role> $roles */
    private function assertAssignable(User $actor, array $roles): void
    {
        $allowed = $this->access->assignableRoles($actor);

        foreach ($roles as $role) {
            $this->authorize(in_array($role, $allowed, true));
        }
    }

    private function authorize(bool $allowed): void
    {
        throw_unless($allowed, AuthorizationException::class, __('Vous n\'avez pas le droit de faire cette action.'));
    }
}
