<div class="max-w-5xl space-y-6">
    <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">{{ $athlete ? __('Modifier :full_name', ['full_name' => $athlete->full_name]) : __('Nouvel athlète') }}</h1>
    <form wire:submit="submit" class="card space-y-6">
        <h2 class="eyebrow">{{ __('Identité') }}</h2>
        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            <x-field name="last_name" :label="__('Nom')" required />
            <x-field name="first_name" :label="__('Prénoms')" required />
            <x-field name="birth_date" :label="__('Date de naissance')" type="date" max="{{ today()->toDateString() }}" required wire:change="$refresh" />
            <x-select name="sex" :label="__('Sexe')" required wire:change="$refresh">
                <option value="">{{ __('Choisir…') }}</option>
                @foreach (App\Enums\Sex::cases() as $option) <option value="{{ $option->value }}">{{ $option->personLabel() }}</option> @endforeach
            </x-select>
            <x-field name="photo" :label="__('Photo (facultatif)')" type="file" accept="image/jpeg,image/png,image/webp" :hint="__('JPG, PNG ou WebP, 2 Mo au plus.')" />
        </div>
        <h2 class="eyebrow">Judo</h2>
        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @if ($athlete)
                <div><p class="mb-1.5 text-sm font-semibold">{{ __('Club') }}</p><p class="py-3">{{ $athlete->club->name }}</p></div>
            @else
                <x-select name="club_id" :label="__('Club')" required>
                    <option value="">{{ __('Choisir…') }}</option>
                    @foreach ($clubs as $club) <option value="{{ $club->id }}">{{ $club->name }}</option> @endforeach
                </x-select>
            @endif
            <x-select name="grade_id" :label="__('Grade')" required>
                <option value="">{{ __('Choisir…') }}</option>
                @foreach ($grades as $grade) <option value="{{ $grade->id }}">{{ __($grade->name) }} · {{ Str::lower(__($grade->belt)) }}</option> @endforeach
            </x-select>
            <x-select name="weight_category_id" :label="__('Catégorie de poids')" :disabled="! $weights?->isNotEmpty()">
                <option value="">{{ match (true) { $weights === null => __('Indiquez la date et le sexe'), $weights->isEmpty() => __('Aucune définie pour cet âge'), default => __('Choisir…') } }}</option>
                @foreach ($weights ?? [] as $weight) <option value="{{ $weight->id }}">{{ $weight->label }} · {{ __($weight->ageCategory->name) }}</option> @endforeach
            </x-select>
        </div>
        @if ($minor || ! $athlete)
            <h2 class="eyebrow">{{ __('Consentement · loi n° 2024/017') }}</h2>
        @endif
        @if ($minor)
            <div class="space-y-5 rounded-2xl bg-warm p-5" wire:key="guardian">
                <p class="text-sm font-semibold">{{ __('Cet athlète est mineur : l\'accord d\'un parent ou tuteur est obligatoire.') }}</p>
                <x-field name="guardian_name" :label="__('Nom complet du parent ou tuteur')" />
                <x-checkbox name="guardian_consent">{{ __('Le parent ou tuteur accepte l\'enregistrement de ces données et la fiche publique:choice.', ['choice' => $athlete ? ' '.__('(à cocher si le parent ou tuteur change)') : '']) }}</x-checkbox>
            </div>
        @endif
        @if (! $athlete)
            <x-checkbox name="consent">{{ __('L\'athlète accepte l\'enregistrement de ses données et la publication de sa fiche publique (nom, club, grade, catégorie, résultats).') }}</x-checkbox>
        @endif
        <div class="flex justify-between gap-3">
            <a href="{{ route('athletes', $athlete ? ['athlete' => $athlete->id] : []) }}" class="btn btn-light">{{ __('Annuler') }}</a>
            <button class="btn btn-primary" wire:loading.attr="disabled">{{ $athlete ? __('Enregistrer') : __('Créer la fiche') }}</button>
        </div>
    </form>
</div>
