<div class="max-w-5xl space-y-6">
    <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">{{ $club ? 'Modifier « '.$club->name.' »' : 'Nouveau club' }}</h1>
    <form wire:submit="submit" class="card space-y-6">
        <h2 class="eyebrow">Le club</h2>
        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            <x-field name="name" label="Nom du club" required />
            <x-field name="acronym" label="Sigle (facultatif)" maxlength="10" />
            <x-field name="city" label="Ville" required />
            <x-select name="region_id" label="Région" required>
                <option value="">Choisir…</option>
                @foreach ($regions as $region) <option value="{{ $region->id }}">{{ $region->name }}</option> @endforeach
            </x-select>
            <x-field name="address" label="Adresse (facultatif)" />
            <x-field name="founded_on" label="Date de création (facultatif)" type="date" />
        </div>
        <h2 class="eyebrow">Responsable du club · son e-mail sert à se connecter</h2>
        @if ($club?->manager)
            <p class="text-sm">Responsable actuel : <strong>{{ $club->manager->full_name }}</strong> ({{ $club->manager->email }}). Remplissez ces champs seulement pour le remplacer.</p>
        @endif
        <div class="grid gap-5 sm:grid-cols-2">
            <x-field name="manager.last_name" label="Nom" />
            <x-field name="manager.first_name" label="Prénom" />
            <x-field name="manager.email" label="Adresse e-mail" type="email" hint="Si ce compte existe déjà, il est rattaché au club. Sinon, une invitation est envoyée." />
            <x-field name="manager.phone" label="Téléphone (facultatif)" type="tel" />
        </div>
        <h2 class="eyebrow">Dojo</h2>
        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            <x-field name="dojo" label="Salle (facultatif)" />
            <x-field name="tatami_count" label="Tatamis (facultatif)" type="number" min="1" max="20" />
            <x-field name="logo" label="Logo (facultatif)" type="file" accept="image/jpeg,image/png,image/webp" hint="JPG, PNG ou WebP, 2 Mo au plus." />
        </div>
        <div class="flex justify-between gap-3">
            <a href="{{ route('clubs', $club ? ['club' => $club->id] : []) }}" class="btn btn-light">Annuler</a>
            <button class="btn btn-primary" wire:loading.attr="disabled">{{ $club ? 'Enregistrer' : 'Créer le club' }}</button>
        </div>
    </form>
</div>
