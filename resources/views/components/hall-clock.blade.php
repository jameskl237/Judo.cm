{{-- Chaque chiffre garde sa place : le temps ne tremble pas. --}}
<p role="timer" x-bind:aria-label="clock" {{ $attributes->class('clock') }} x-bind:class="state.golden && 'golden'"><template x-for="(char, i) in clock.split('')" x-bind:key="i"><span x-bind:class="char === ':' && 'sep'" x-text="char"></span></template></p>
