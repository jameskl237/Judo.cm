<div class="max-w-3xl space-y-6">
    <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">{{ __('Transférer :full_name', ['full_name' => $athlete->full_name]) }}</h1>
    <form wire:submit="submit" class="card space-y-6">
        <p>{{ __('Club actuel :') }} <strong>{{ $athlete->club->name }}</strong></p>
        <x-select name="to_club_id" :label="__('Nouveau club')">
            <option value="">{{ __('Choisir…') }}</option>
            @foreach ($clubs as $club) <option value="{{ $club->id }}">{{ $club->name }} · {{ $club->city }}</option> @endforeach
        </x-select>
        <p class="text-sm text-muted">
            {{ __('Le nouveau club doit d\'abord accepter, puis la fédération valide. Un refus de l\'un ou de l\'autre annule la demande. L\'athlète reste dans son club actuel jusqu\'à la validation finale.') }}
            @if ($athlete->currentLicence) {{ __('Sa licence :season le suivra, sans nouveau paiement.', ['season' => $athlete->currentLicence->season->name]) }} @endif
        </p>
        <div class="flex justify-between gap-3">
            <a href="{{ route('athletes', ['athlete' => $athlete->id]) }}" class="btn btn-light">{{ __('Annuler') }}</a>
            <button class="btn btn-primary" wire:loading.attr="disabled">{{ __('Demander le transfert') }}</button>
        </div>
    </form>
</div>
