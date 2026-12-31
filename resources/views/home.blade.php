@php
    $account = auth()->user();
    $space = $account ? ['url' => route('dashboard'), 'label' => __('Mon espace')] : ['url' => route('login'), 'label' => __('Se connecter')];
    $visitor = App\Services\Identity\Navigation::visitor();
    $anchors = ['#direct' => __('Direct'), '#academie' => __('Académie'), '#appli' => __('Application'), '#calendrier' => __('Calendrier'), '#espaces' => __('Espaces')];
    $belts = [['Ceinture blanche', '6e kyu', '#ffffff'], ['Ceinture jaune', '5e kyu', '#FCD116'], ['Ceinture orange', '4e kyu', '#f47b20'], ['Ceinture verte', '3e kyu', '#35a877'], ['Ceinture bleue', '2e kyu', '#1E3FB8'], ['Ceinture marron', '1er kyu', '#6b3a1e'], ['Ceinture noire', '1er dan', '#1c1c21']];
    $steps = ['Kumi-kata' => __('La garde : revers et manche'), 'Kuzushi' => __('Uke est tiré sur la pointe des pieds'), 'Tsukuri' => __('Tori pivote et passe sous le centre de gravité'), 'Kake' => __('Les jambes se tendent, uke bascule')];
    $spaces = [
        [__('Athlète'), __('Licence numérique, résultats, vidéos et passages de dan.')],
        [__('Club'), __('Licences, engagements, paiements et transferts.')],
        [__('Arbitre'), __('Disponibilités, convocations et combats.')],
        [__('Table et organisation'), __('Pesée, tirage, tatamis et vidéo.')],
        [__('Fédération'), __('Clubs, validations, paiements et annonces.')],
        [__('Expert'), __('Contenus de l’Académie et jurys de grades.')],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" class="plat">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#007a5e">
    <title>{{ __('Judo.cm, le judo camerounais en direct') }}</title>
    <meta name="description" content="{{ __('Calendrier, résultats, classements et fiches des judokas, mis à jour à la fin de chaque combat.') }}">
    @fonts(['plus-jakarta-sans', 'anton', 'archivo-black'])
    <script>{let m;try{m=localStorage.getItem('judo-mode')}catch{}document.documentElement.dataset.mode=m==='dark'?'dark':'light'}</script>
    @vite(['resources/css/app.css', 'resources/css/home.css', 'resources/js/app.js', 'resources/js/home.js'])
</head>
<body>
    <div class="flag" aria-hidden="true"></div>
    <header>
        <a class="logo" href="{{ route('home') }}" aria-label="{{ __('Judo.cm, accueil') }}"><x-logo class="text-xl!" /></a>
        <nav aria-label="{{ __('Navigation principale') }}">@foreach ($anchors as $target => $label) <a href="{{ $target }}">{{ $label }}</a> @endforeach</nav>
        <div id="outils">
            <x-language-switcher />
            <button type="button" id="mode" aria-label="{{ __('Mode sombre') }}" aria-pressed="false"><svg class="soleil" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.5 14.5A8.5 8.5 0 0 1 9.5 3.5a8.5 8.5 0 1 0 11 11z"/></svg><svg class="lune" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="4.2"/><path d="M12 2.5v2.5M12 19v2.5M2.5 12H5M19 12h2.5M5.3 5.3L7 7M17 17l1.7 1.7M18.7 5.3L17 7M7 17l-1.7 1.7"/></svg></button>
        </div>
        <a class="btn vert" href="{{ $space['url'] }}">{{ $space['label'] }}</a>
        <details id="menu" x-data x-on:click.outside="$el.open = false" x-on:keydown.escape="$el.open = false">
            <summary aria-label="{{ __('Menu') }}"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg></summary>
            <div>@foreach ($visitor as $link) <a href="{{ route($link['route']) }}">{{ $link['label'] }}</a> @endforeach <a href="{{ route('search') }}">{{ __('Rechercher') }}</a><a href="{{ $space['url'] }}">{{ $space['label'] }}</a></div>
        </details>
    </header>

    <main>
        <section id="hero">
            <div id="fb" aria-hidden="true">JUDO</div>
            <canvas id="c1" role="img" aria-label="{{ __('Le mot JUDO en 3D, entouré d’une ceinture. Glissez pour le faire tourner.') }}"></canvas>
            <div id="zone"></div>
            <div class="foot">
                <div>
                    @if ($season) <span class="sai">{{ __('Saison :season', ['season' => $season->name]) }}</span> @endif
                    <h1>{{ __('Le judo camerounais, en direct et au même endroit.') }}</h1>
                    <p>{{ __('Calendrier, résultats, classements et fiches des judokas, mis à jour à la fin de chaque combat.') }}</p>
                    <form id="find" action="{{ route('search') }}" role="search"><input name="q" type="search" required minlength="2" aria-label="{{ __('Rechercher un athlète, un club ou un événement') }}" placeholder="{{ __('Athlète, club ou compétition') }}"><button class="btn rouge">{{ __('Rechercher') }}</button></form>
                </div>
                <div>
                    <div id="ceinture">
                        <div id="gn"><span id="gname" aria-live="polite">{{ __('Ceinture noire') }}, {{ __('1er dan') }}</span><button type="button" id="tie" data-tie="{{ __('Nouer la ceinture') }}" data-untie="{{ __('Dénouer la ceinture') }}">{{ __('Dénouer la ceinture') }}</button></div>
                        <div id="belts" role="group" aria-label="{{ __('Choisir la couleur de la ceinture') }}">@foreach ($belts as [$belt, $grade, $color]) <button type="button" style="--c:{{ $color }}" data-color="{{ $color }}" aria-label="{{ __($belt) }}, {{ __($grade) }}" aria-pressed="{{ $loop->last ? 'true' : 'false' }}"><i></i></button> @endforeach</div>
                    </div>
                    <livewire:home.live-contest summary />
                </div>
            </div>
        </section>

        <section id="direct" aria-label="{{ __('Tableau du combat en direct') }}"><div id="board"><livewire:home.live-contest /></div></section>

        <section id="visite" class="sec"><div class="in">
            <div class="head"><h2>{{ __('Tout suivre, sans compte') }}</h2><p>{{ __('Ces pages sont ouvertes à tous. Un compte ne sert qu’aux licenciés, aux clubs et à l’organisation.') }}</p></div>
            <ul>@foreach ($visitor as $link) <li><a href="{{ route($link['route']) }}"><h3>{{ $link['label'] }}</h3><p>{{ $link['hint'] }}</p><x-icon name="chevron" /></a></li> @endforeach</ul>
        </div></section>

        <section id="academie"><div class="stick">
            <canvas id="c2" role="img" aria-label="{{ __('Deux judokas en 3D exécutent ippon seoi nage') }}"></canvas>
            <div class="top"><h2>{{ __('L’Académie décompose chaque technique') }}</h2><p><span class="anime">{{ __('Faites défiler pour avancer ou reculer dans ippon seoi nage. Tori est en bleu, uke en blanc.') }}</span><span class="fixe">{{ __('Ippon seoi nage, en quatre temps.') }}</span><br><a class="btn" href="{{ route('academy') }}">{{ __('Ouvrir l’Académie') }}</a></p></div>
            <div id="steps">@foreach ($steps as $name => $text) <button type="button"><b lang="ja-Latn">{{ $name }}</b><span>{{ $text }}</span></button> @endforeach</div>
        </div></section>

        <section id="appli" class="sec">
            <div class="in head"><h2>{{ __('Tout votre judo dans l’application') }}</h2><p>{{ __('Licence, engagements, direct et formation, pour les athlètes comme pour les clubs. Application en préparation : les noms, les prix et les résultats affichés sont des exemples.') }}</p></div>
            <div id="rail" tabindex="0" role="group" aria-label="{{ __('Écrans de l’application, flèches gauche et droite pour changer') }}">@include('home.screens')</div>
            <div class="in cap"><button type="button" class="btn" id="prev">{{ __('Précédent') }}</button><div aria-live="polite"><h3 id="ct"></h3><p id="cd"></p></div><button type="button" class="btn" id="next">{{ __('Suivant') }}</button></div>
        </section>

        <section id="calendrier" class="sec"><div class="in"><h2>{{ __('Calendrier des événements') }}</h2><livewire:home.upcoming-events /></div></section>

        <section id="espaces" class="sec"><div class="in">
            <div class="head"><h2>{{ __('Un espace pour chaque rôle') }}</h2><p>{{ __('Chacun se connecte avec son compte et retrouve uniquement les outils de sa mission.') }}</p></div>
            <div id="esp">@foreach ($spaces as [$name, $text]) <div><h3>{{ $name }}</h3><p>{{ $text }}</p></div> @endforeach</div>
            <p class="plus"><a class="btn vert" href="{{ $space['url'] }}">{{ $space['label'] }}</a>@guest <a class="btn" href="{{ route('register') }}">{{ __('Créer un compte') }}</a>@endguest</p>
        </div></section>
    </main>

    <footer><div class="in"><b class="nom">Judo.cm</b>@foreach ($visitor as $link) <a href="{{ route($link['route']) }}">{{ $link['label'] }}</a> @endforeach <a href="#hero">{{ __('Haut de page') }}</a></div></footer>
</body>
</html>
