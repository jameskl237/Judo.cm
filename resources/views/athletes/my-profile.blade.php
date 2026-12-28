<div class="max-w-3xl space-y-6">
    <x-page-header title="Ma fiche" :subtitle="$athlete->club->name.' · '.$athlete->club->region->name">
        <a href="{{ route('judokas.show', $athlete) }}" class="btn btn-light">Fiche publique</a>
    </x-page-header>
    <x-status />
    <section class="card">
        <div class="flex items-center gap-4">
            <x-athlete-photo :$athlete size="size-20 text-2xl" />
            <h2 class="text-xl font-extrabold">{{ $athlete->full_name }}</h2>
        </div>
        <x-details class="mt-6" :rows="[
            'Naissance' => $athlete->birth_date->format('d/m/Y'),
            'Sexe' => $athlete->sex->personLabel(),
            'Catégorie d’âge' => $ageCategory?->name,
            'Catégorie de poids' => $athlete->weightCategory?->label,
            'Grade' => $athlete->grade->name.' · ceinture '.Str::lower($athlete->grade->belt),
        ]" />
        <p class="mt-3 text-sm text-muted">Une erreur dans ces informations ? Demandez la correction à votre club.</p>
    </section>
    <form wire:submit="save" class="card space-y-5">
        <h2 class="text-lg font-extrabold">Changer ma photo</h2>
        <x-field name="photo" label="Nouvelle photo" type="file" accept="image/jpeg,image/png,image/webp" hint="JPG, PNG ou WebP, 2 Mo au plus." required />
        <button class="btn btn-primary" wire:loading.attr="disabled">Enregistrer la photo</button>
    </form>
</div>
