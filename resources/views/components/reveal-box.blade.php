@props(['box'])
{{-- Une poule ou un combat du premier tour ; chaque nom reste caché jusqu'à son tour (resources/js/draw-show.js). --}}
<li {{ $attributes->class('reveal-box') }}>
    <span class="reveal-title">{{ $box['title'] }}</span>
    @foreach ($box['slots'] as $slot)
        @if ($entry = $slot['entry'])
            <span data-slot="{{ $entry->id }}" class="reveal-slot" x-bind:class="{ 'is-in': placed['{{ $entry->id }}'], 'is-new': latest === '{{ $entry->id }}' }">
                <i @class(['blue' => $slot['blue']])></i>
                <span class="reveal-who"><b>{{ $entry->person_name }}</b><small>{{ $entry->club->name }}</small></span>
                @if ($slot['seed']) <em>{{ __('TS:seeds', ['seeds' => $slot['seed']]) }}</em> @endif
            </span>
        @else
            <span class="reveal-slot is-bye">{{ __('Exempt') }}</span>
        @endif
    @endforeach
</li>
