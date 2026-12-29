<div class="max-w-5xl space-y-6">
    <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">{{ $club ? __('Modifier « :club »', ['club' => $club->name]) : __('Nouveau club') }}</h1>
    <form wire:submit="submit" class="card space-y-6">
        <h2 class="eyebrow">{{ __('Le club') }}</h2>
        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            <x-field name="name" :label="__('Nom du club')" required />
            <x-field name="acronym" :label="__('Sigle (facultatif)')" maxlength="10" />
            <x-field name="city" :label="__('Ville')" required />
            <x-select name="region_id" :label="__('Région')" required>
                <option value="">{{ __('Choisir…') }}</option>
                @foreach ($regions as $region) <option value="{{ $region->id }}">{{ $region->name }}</option> @endforeach
            </x-select>
            <x-field name="address" :label="__('Adresse (facultatif)')" />
            <x-field name="founded_on" :label="__('Date de création (facultatif)')" type="date" />
        </div>
        <h2 class="eyebrow">{{ __('Responsable du club · son e-mail sert à se connecter') }}</h2>
        @if ($club?->manager)
            <p class="text-sm">{{ __('Responsable actuel :') }} <strong>{{ $club->manager->full_name }}</strong> {{ __('(:email). Remplissez ces champs seulement pour le remplacer.', ['email' => $club->manager->email]) }}</p>
        @endif
        <div class="grid gap-5 sm:grid-cols-2">
            <x-field name="manager.last_name" :label="__('Nom')" />
            <x-field name="manager.first_name" :label="__('Prénom')" />
            <x-field name="manager.email" :label="__('Adresse e-mail')" type="email" :hint="__('Si ce compte existe déjà, il est rattaché au club. Sinon, une invitation est envoyée.')" />
            <x-field name="manager.phone" :label="__('Téléphone (facultatif)')" type="tel" />
        </div>
        <h2 class="eyebrow">{{ __('Dojo') }}</h2>
        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            <x-field name="dojo" :label="__('Salle (facultatif)')" />
            <x-field name="tatami_count" :label="__('Tatamis (facultatif)')" type="number" min="1" max="20" />
            <x-field name="logo" :label="__('Logo (facultatif)')" type="file" accept="image/jpeg,image/png,image/webp" :hint="__('JPG, PNG ou WebP, 2 Mo au plus.')" />
        </div>
        <div class="flex justify-between gap-3">
            <a href="{{ route('clubs', $club ? ['club' => $club->id] : []) }}" class="btn btn-light">{{ __('Annuler') }}</a>
            <button class="btn btn-primary" wire:loading.attr="disabled">{{ $club ? __('Enregistrer') : __('Créer le club') }}</button>
        </div>
    </form>
</div>
