@props(['won' => true, 'bronze' => false])
{{-- Médaille d'or ou de bronze au ruban du Cameroun ; grise tant que le vainqueur n'est pas connu. --}}
<svg viewBox="0 0 24 32" aria-hidden="true" {{ $attributes->class('h-12 w-9 shrink-0') }}>{!! App\Services\Competition\DrawSheet::medal($won, $bronze) !!}</svg>
