<?php

namespace App\Services\Athletes;

use App\Enums\ReferenceList;
use App\Enums\Sex;
use App\Models\AgeCategory;
use App\Models\Athlete;
use App\Models\Club;
use App\Models\User;
use App\Models\WeightCategory;
use App\Services\Federation\SettingsService;
use App\Services\Identity\AccessService;
use App\Services\Identity\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Fiches des athlètes (ATH-01, ATH-03). Le changement de club (transfert, ATH-02) ne passe pas par ici. */
#[Scoped]
class AthleteService
{
    private const FIELDS = ['last_name', 'first_name', 'birth_date', 'sex', 'grade_id', 'weight_category_id'];

    /** @var Collection<int, AgeCategory>|null */
    private ?Collection $ageCategories = null;

    public function __construct(
        private AccessService $access,
        private SettingsService $settings,
        private AuditLogger $audit,
    ) {}

    /** @param array<string, mixed> $input */
    public function create(User $actor, Club $club, array $input, ?UploadedFile $photo = null): Athlete
    {
        $athlete = new Athlete;
        $athlete->club()->associate($club);
        $this->authorize($actor, $athlete);

        if (! $club->active) {
            throw ValidationException::withMessages(['club_id' => 'Ce club est désactivé.']);
        }

        return $this->save($actor, $athlete, $input, $photo);
    }

    /**
     * Seuls les champs présents dans $input sont modifiés.
     *
     * @param  array<string, mixed>  $input
     */
    public function update(User $actor, Athlete $athlete, array $input, ?UploadedFile $photo = null): Athlete
    {
        $this->authorize($actor, $athlete);
        $current = [
            ...$athlete->only([...self::FIELDS, 'guardian_name']),
            'birth_date' => $athlete->birth_date->toDateString(),
            'sex' => $athlete->sex->value,
        ];

        return $this->save($actor, $athlete, [...$current, ...$input], $photo);
    }

    /** Athlètes dont ce compte peut ouvrir la fiche complète. @return Builder<Athlete> */
    public function managedBy(User $actor): Builder
    {
        $clubIds = $this->access->athleteClubIds($actor);

        return Athlete::query()->when($clubIds !== null, fn ($query) => $query->whereIn('club_id', $clubIds));
    }

    /** Âge atteint dans l'année civile : la première tranche des paramètres qui convient. */
    public function ageCategory(Athlete $athlete): ?AgeCategory
    {
        $this->ageCategories ??= $this->settings->entries(ReferenceList::AgeCategories, onlyActive: true);
        $age = $this->sportingAge($athlete->birth_date);

        return $this->ageCategories->first(fn (AgeCategory $category): bool => $this->accepts($category, $age));
    }

    /**
     * Catégories de poids ouvertes à cet âge et à ce sexe.
     *
     * @return Collection<int, WeightCategory>
     */
    public function weightCategories(CarbonInterface $birthDate, Sex $sex): Collection
    {
        $age = $this->sportingAge($birthDate);

        return WeightCategory::with('ageCategory')->where('active', true)->where('sex', $sex)
            ->orderBy('position')->orderBy('id')->get()
            ->filter(fn (WeightCategory $weight): bool => $weight->ageCategory->active && $this->accepts($weight->ageCategory, $age))
            ->values();
    }

    private function sportingAge(CarbonInterface $birthDate): int
    {
        return today()->year - $birthDate->year;
    }

    private function accepts(AgeCategory $category, int $age): bool
    {
        return $age >= $category->min_age && ($category->max_age === null || $age <= $category->max_age);
    }

    /** @param array<string, mixed> $input */
    private function save(User $actor, Athlete $athlete, array $input, ?UploadedFile $photo): Athlete
    {
        $data = $this->validate($input, $athlete, $photo);
        $oldPhoto = $athlete->photo_path;
        $newPhoto = $photo?->store('athletes', 'local') ?: null;

        try {
            DB::transaction(function () use ($actor, $athlete, $data, $newPhoto) {
                $athlete->fill(collect($data)->only(self::FIELDS)->all());
                $athlete->forceFill(['consented_at' => $athlete->consented_at ?? now()]);

                if ($athlete->isMinor()) {
                    $athlete->forceFill(['guardian_name' => $data['guardian_name']]);

                    if ($athlete->guardian_consented_at === null || $athlete->isDirty('guardian_name')) {
                        $athlete->forceFill(['guardian_consented_at' => now()]);
                    }
                }

                if ($newPhoto) {
                    $athlete->forceFill(['photo_path' => $newPhoto]);
                }

                $isNew = ! $athlete->exists;

                if ($changed = array_keys($athlete->getDirty())) {
                    $athlete->save();
                    // Le journal garde le nom des champs, pas les données personnelles.
                    $this->audit->record($isNew ? 'athlete.creation' : 'athlete.modification', $actor, $athlete, ['champs' => $changed]);
                }
            });
        } catch (Throwable $e) {
            if ($newPhoto) {
                Storage::disk('local')->delete($newPhoto);
            }

            throw $e;
        }

        if ($newPhoto && $oldPhoto) {
            Storage::disk('local')->delete($oldPhoto);
        }

        return $athlete->refresh();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function validate(array $input, Athlete $athlete, ?UploadedFile $photo): array
    {
        $input = array_map(fn (mixed $value): mixed => is_string($value) ? (Str::squish($value) ?: null) : $value, $input);

        $identity = Validator::make($input, [
            'last_name' => ['required', 'string', 'max:100'],
            'first_name' => ['required', 'string', 'max:100'],
            'birth_date' => ['bail', 'required', 'date_format:Y-m-d', 'after:1920-01-01', 'before_or_equal:today'],
            'sex' => ['required', Rule::enum(Sex::class)],
        ])->validate();

        $person = new Athlete($identity);
        $weights = $this->weightCategories($person->birth_date, $person->sex)->modelKeys();
        $guardianChanged = $athlete->guardian_consented_at === null || ($input['guardian_name'] ?? null) !== $athlete->guardian_name;

        // Un grade désactivé reste accepté pour un athlète qui l'a déjà.
        $grade = Rule::exists('grades', 'id')->where(fn ($query) => $query->where(
            fn ($query) => $query->where('active', true)->orWhere('id', $athlete->grade_id)
        ));
        $duplicate = Rule::unique('athletes', 'last_name')->ignore($athlete)
            ->where('first_name', $identity['first_name'])->where('birth_date', $person->birth_date->startOfDay());

        return [...$identity, ...Validator::make([...$input, 'photo' => $photo], [
            'last_name' => [$duplicate],
            'grade_id' => ['required', 'string', $grade],
            // Facultatif tant que la fédération n'a pas défini de catégories pour cet âge.
            'weight_category_id' => [$weights ? 'required' : 'nullable', 'string', Rule::in($weights)],
            'consent' => $athlete->exists ? [] : ['required', 'accepted'],
            'guardian_name' => $person->isMinor() ? ['required', 'string', 'max:200'] : [],
            'guardian_consent' => $person->isMinor() && $guardianChanged ? ['required', 'accepted'] : [],
            'photo' => ['nullable', 'image', 'mimes:jpg,png,webp', 'max:2048'],
        ], [
            'last_name.unique' => 'Un athlète avec ce nom, ce prénom et cette date de naissance existe déjà. Contactez la fédération.',
            'weight_category_id.in' => "Cette catégorie de poids ne correspond pas à l'âge ou au sexe.",
            'consent.*' => "Le consentement de l'athlète est obligatoire.",
            'guardian_consent.*' => "L'accord du parent ou tuteur est obligatoire pour un mineur.",
        ])->validate()];
    }

    private function authorize(User $actor, Athlete $athlete): void
    {
        throw_unless(
            $this->access->canManageAthletes($actor, $athlete->club_id),
            AuthorizationException::class, "Vous n'avez pas le droit de gérer les athlètes de ce club.",
        );
    }
}
