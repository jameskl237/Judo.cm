{{-- Fond de l'ippon : un flux de lumière dorée traverse la bande, des lucioles montent. Décor seulement, animé dans hall.css. --}}
<div class="gold" aria-hidden="true">
    <svg viewBox="0 0 100 20" preserveAspectRatio="none">
        @foreach (['M-6 17 C 14 21, 24 3, 46 9 S 78 19, 106 3', 'M-6 10 C 18 -1, 30 19, 54 12 S 84 1, 106 12', 'M-6 19 C 22 14, 40 20, 60 7 S 88 6, 106 -1'] as $path)
            <g style="--i: {{ $loop->index }}">@foreach ([[7, .035], [6, .035], [5.1, .04], [4.3, .045], [3.5, .05], [2.8, .06], [2.1, .08], [1.5, .11], [1, .18], [.6, .4], [.22, 1]] as [$width, $light])<path d="{{ $path }}" pathLength="1" stroke-width="{{ $width }}" stroke-opacity="{{ $light }}" />@endforeach</g>
        @endforeach
    </svg>
    {{-- Aspect dispersé, mais toujours le même : chaque valeur, de 0 à 1, est tirée du numéro de la luciole. --}}
    @php($spread = fn (int $i, string $what): float => (crc32("{$what}-{$i}-luciole") % 1000) / 1000)
    @foreach (range(1, 46) as $i)
        <i style="--x: {{ round(($i - 1 + $spread($i, 'x')) / 46 * 100, 1) }}%; --s: {{ round(.35 + $spread($i, 'taille') ** 2 * .75, 2) }}; --t: {{ round(1.7 + $spread($i, 'temps') * 1.7, 2) }}s; --d: {{ round($spread($i, 'attente') * 1.5, 2) }}s; --m: {{ round(($spread($i, 'écart') - .5) * 7, 1) }}"></i>
    @endforeach
</div>
