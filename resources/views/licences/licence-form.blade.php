<div class="max-w-3xl space-y-6">
    <div>
        <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">Nouvelle licence</h1>
        <p class="mt-1 text-muted">{{ $season ? "Saison {$season->name}, valable jusqu'au {$season->ends_on->isoFormat('LL')}" : "Aucune saison n'est ouverte." }}</p>
    </div>
    <form wire:submit="submit" class="card space-y-6">
        <div class="grid gap-5 sm:grid-cols-2">
            <x-select name="function" label="Type de licence" wire:change="$refresh">
                @foreach ($functions as $option) <option value="{{ $option->value }}">{{ $option->label() }}</option> @endforeach
            </x-select>
            <x-select name="club_id" label="Club" wire:change="$refresh">
                <option value="">Choisir…</option>
                @foreach ($clubs as $club) <option value="{{ $club->id }}">{{ $club->name }}</option> @endforeach
            </x-select>
        </div>
        @if ($function === 'athlete')
            <x-select name="athlete_id" label="Athlète" wire:key="athlete-{{ $club_id }}">
                <option value="">{{ $club_id === '' ? "Choisissez d'abord un club" : ($athletes->isEmpty() ? 'Tous les athlètes ont déjà une demande' : 'Choisir…') }}</option>
                @foreach ($athletes as $athlete) <option value="{{ $athlete->id }}">{{ $athlete->full_name }}</option> @endforeach
            </x-select>
            <p class="text-sm">Il n'est pas dans la liste ? <a href="{{ route('athletes.create') }}" class="link">Créer sa fiche</a></p>
        @else
            <x-field name="email" label="Adresse e-mail de son compte" type="email" hint="La fédération crée les comptes des coachs et des arbitres." />
        @endif
        <div class="flex justify-between gap-3">
            <a href="{{ route('licences') }}" class="btn btn-light">Annuler</a>
            <button class="btn btn-primary" wire:loading.attr="disabled">Enregistrer la demande</button>
        </div>
    </form>
</div>
