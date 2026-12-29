<?php

namespace App\Services\Federation;

use App\Enums\Role;
use App\Models\Club;
use App\Models\User;
use App\Services\Identity\AccessService;
use App\Services\Identity\AccountService;
use App\Services\Identity\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Clubs et rattachement de leur responsable (ADM-03). */
class ClubService
{
    private const FIELDS = ['name', 'acronym', 'city', 'region_id', 'address', 'founded_on', 'dojo', 'tatami_count'];

    public function __construct(
        private AccessService $access,
        private AccountService $accounts,
        private AuditLogger $audit,
    ) {}

    /**
     * Le responsable est facultatif ; s'il n'a pas de compte, il reçoit une invitation.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>|null  $manager
     */
    public function create(User $actor, array $input, ?array $manager = null, ?UploadedFile $logo = null): Club
    {
        return $this->save($actor, new Club, $input, $manager, $logo);
    }

    /**
     * Seuls les champs présents dans $input sont modifiés.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>|null  $manager
     */
    public function update(User $actor, Club $club, array $input, ?array $manager = null, ?UploadedFile $logo = null): Club
    {
        $current = [...$club->only(self::FIELDS), 'founded_on' => $club->founded_on?->toDateString()];

        return $this->save($actor, $club, [...$current, ...$input], $manager, $logo);
    }

    public function setActive(User $actor, Club $club, bool $active): void
    {
        $this->authorize($actor);

        if ($club->active === $active) {
            return;
        }

        DB::transaction(function () use ($actor, $club, $active) {
            $club->forceFill(['active' => $active])->save();
            $this->audit->record($active ? 'club.reactivation' : 'club.desactivation', $actor, $club);
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>|null  $manager
     */
    private function save(User $actor, Club $club, array $input, ?array $manager, ?UploadedFile $logo): Club
    {
        $this->authorize($actor);
        $data = $this->validate($input, $club, $logo);
        $oldLogo = $club->logo_path;
        $newLogo = $logo?->store('clubs', 'public') ?: null;

        try {
            DB::transaction(function () use ($actor, $club, $data, $manager, $newLogo) {
                $club->fill($data);

                if ($newLogo) {
                    $club->forceFill(['logo_path' => $newLogo]);
                }

                $isNew = ! $club->exists;
                $changed = array_keys($club->getDirty());

                if ($changed) {
                    $club->save();
                    $this->audit->record($isNew ? 'club.creation' : 'club.modification', $actor, $club, ['champs' => $changed]);
                }

                if ($manager !== null) {
                    $this->assignManager($actor, $club, $manager);
                }
            });
        } catch (Throwable $e) {
            if ($newLogo) {
                Storage::disk('public')->delete($newLogo);
            }

            throw $e;
        }

        if ($newLogo && $oldLogo) {
            Storage::disk('public')->delete($oldLogo);
        }

        return $club->refresh();
    }

    /** @param array<string, mixed> $manager */
    private function assignManager(User $actor, Club $club, array $manager): void
    {
        try {
            $email = $manager['email'] ?? null;
            $user = is_string($email) ? User::where('email', Str::lower(trim($email)))->first() : null;
            $user ??= $this->accounts->invite($actor, $manager, [Role::ClubManager->value], twoFactor: true);
            $this->accounts->assignClubManager($actor, $user, $club->id);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn (array $messages, string $key) => ["manager.$key" => $messages])->all()
            );
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function validate(array $input, Club $club, ?UploadedFile $logo): array
    {
        $input = array_map(fn (mixed $value): mixed => is_string($value) ? (Str::squish($value) ?: null) : $value, $input);

        // Une région désactivée reste acceptée pour un club qui l'a déjà.
        $region = Rule::exists('regions', 'id')->where(fn ($query) => $query->where('active', true)->orWhere('id', $club->region_id));

        return collect(Validator::make([...$input, 'logo' => $logo], [
            'name' => ['required', 'string', 'max:120', Rule::unique('clubs')->ignore($club)],
            'acronym' => ['nullable', 'string', 'max:10'],
            'city' => ['required', 'string', 'max:80'],
            'region_id' => ['required', 'string', $region],
            'address' => ['nullable', 'string', 'max:255'],
            'founded_on' => ['nullable', 'date_format:Y-m-d', 'after:1900-01-01', 'before_or_equal:today'],
            'dojo' => ['nullable', 'string', 'max:120'],
            'tatami_count' => ['nullable', 'integer', 'between:1,20'],
            'logo' => ['nullable', 'image', 'mimes:jpg,png,webp', 'max:2048'],
        ])->validate())->except('logo')->all();
    }

    private function authorize(User $actor): void
    {
        throw_unless($this->access->canManageClubs($actor), AuthorizationException::class, __('Vous n\'avez pas le droit de gérer les clubs.'));
    }
}
