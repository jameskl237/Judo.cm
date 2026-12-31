<form wire:submit="save" class="grid gap-4 rounded-xl bg-paper p-4">
    <div class="grid gap-4 sm:grid-cols-2">
        <x-field name="min_age" type="number" min="5" max="99" :label="__('Âge minimum')" :hint="__('Âge atteint dans l’année du passage.')" required />
        <x-field name="min_months" type="number" min="0" max="240" :label="__('Mois dans le grade précédent')" :hint="__('0 : aucune ancienneté demandée.')" required />
    </div>
    @foreach (['documents' => __('Pièces à déposer, une par ligne'), 'trials' => __('Épreuves, une par ligne')] as $name => $label)
        <div wire:key="{{ $name }}"><label for="{{ $name }}" class="mb-1.5 block text-sm font-semibold">{{ $label }}</label>
            <textarea id="{{ $name }}" wire:model="{{ $name }}" rows="4" class="input"></textarea>
            <x-form-errors :$name class="mt-2" /><x-form-errors name="{{ $name }}.*" class="mt-2" /></div>
    @endforeach
    <p class="text-sm text-muted">{{ __('Ces conditions ne changent plus dès qu’un candidat a un dossier. Vérifiez-les avec le règlement de la fédération.') }}</p>
    <div class="flex flex-wrap gap-3"><button class="btn btn-primary" wire:loading.attr="disabled">{{ __('Enregistrer les conditions') }}</button><button type="button" wire:click="cancel" class="btn btn-light">{{ __('Annuler') }}</button></div>
</form>
