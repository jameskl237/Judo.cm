{{-- Attente au centre de l'écran : le logo de la fédération se dessine. Affiché par resources/js/loader.js. --}}
<div id="loader" class="loader print:hidden" role="status">
    <div class="loader-disc" aria-hidden="true">
        <div class="loader-logo">
            @foreach (['throw', 'kanji', 'fe', 'ca', 'judo'] as $part) <img src="{{ asset('images/federation/logo-loader.webp') }}" alt="" width="400" height="569" class="loader-{{ $part }}"> @endforeach
        </div>
    </div>
    <span class="sr-only">{{ __('Chargement…') }}</span>
</div>
@vite('resources/js/loader.js')
