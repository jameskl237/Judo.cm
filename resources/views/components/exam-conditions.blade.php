@props(['exam'])
{{-- Conditions d'un DAN dans un passage. --}}
<dl {{ $attributes->class('grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2') }}>
    <div><dt class="text-muted">{{ __('Âge minimum') }}</dt><dd class="font-semibold">{{ __(':age ans dans l’année du passage', ['age' => $exam->min_age]) }}</dd></div>
    <div><dt class="text-muted">{{ __('Ancienneté dans le grade précédent') }}</dt><dd class="font-semibold">{{ $exam->min_months ? __(':months mois', ['months' => $exam->min_months]) : __('Aucune') }}</dd></div>
    <div><dt class="text-muted">{{ __('Pièces à déposer') }}</dt><dd class="font-semibold">{{ $exam->documents()->pluck('name')->implode(', ') ?: __('Aucune') }}</dd></div>
    <div><dt class="text-muted">{{ __('Épreuves') }}</dt><dd class="font-semibold">{{ $exam->trials()->pluck('name')->implode(', ') }}</dd></div>
</dl>
