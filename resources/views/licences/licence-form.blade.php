<div class="max-w-3xl space-y-6">
    <div>
        <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">{{ __('Nouvelle licence') }}</h1>
        <p class="mt-1 text-muted">{{ $season ? __('Saison :season, valable jusqu\'au :date', ['season' => $season->name, 'date' => $season->ends_on->isoFormat(__('D MMMM YYYY'))]) : __('Aucune saison n\'est ouverte.') }}</p>
    </div>
    <form wire:submit="submit" class="card space-y-6">
        <div class="grid gap-5 sm:grid-cols-2">
            <x-select name="function" :label="__('Type de licence')" wire:change="$refresh">
                @foreach ($functions as $option) <option value="{{ $option->value }}">{{ $option->label() }}</option> @endforeach
            </x-select>
            <x-select name="club_id" :label="__('Club')" wire:change="$refresh">
                <option value="">{{ __('Choisir…') }}</option>
                @foreach ($clubs as $club) <option value="{{ $club->id }}">{{ $club->name }}</option> @endforeach
            </x-select>
        </div>
        @if ($function === 'athlete')
            <x-select name="athlete_id" :label="__('Athlète')" wire:key="athlete-{{ $club_id }}">
                <option value="">{{ $club_id === '' ? __('Choisissez d\'abord un club') : ($athletes->isEmpty() ? __('Tous les athlètes ont déjà une demande') : __('Choisir…')) }}</option>
                @foreach ($athletes as $athlete) <option value="{{ $athlete->id }}">{{ $athlete->full_name }}</option> @endforeach
            </x-select>
            <p class="text-sm">{{ __('Il n\'est pas dans la liste ?') }} <a href="{{ route('athletes.create') }}" class="link">{{ __('Créer sa fiche') }}</a></p>
        @else
            <x-field name="email" :label="__('Adresse e-mail de son compte')" type="email" :hint="__('La fédération crée les comptes des coachs et des arbitres.')" />
        @endif
        <div class="flex justify-between gap-3">
            <a href="{{ route('licences') }}" class="btn btn-light">{{ __('Annuler') }}</a>
            <button class="btn btn-primary" wire:loading.attr="disabled">{{ __('Enregistrer la demande') }}</button>
        </div>
    </form>
</div>
