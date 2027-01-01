<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#007a5e">
    <meta name="referrer" content="no-referrer">
    <title>{{ __($title ?? 'Connexion') }} · Judo.cm</title>
    <x-theme />
    @fonts
    @vite('resources/css/app.css')
</head>
<body class="min-h-screen lg:grid lg:grid-cols-2 lg:p-6">
    <aside class="relative hidden flex-col justify-between overflow-hidden rounded-3xl bg-linear-to-b from-brand to-brand-dark p-12 text-white lg:flex">
        <svg viewBox="0 0 24 24" class="absolute -top-10 -right-10 size-96 fill-white/10" aria-hidden="true"><path d="m12 1 3 7.5 8 .6-6.100 5.200 2 7.900L12 17.900 5.100 22.200l2-7.900L1 9.100l8-.6z" /></svg>
        <a href="{{ route('home') }}" class="relative w-fit" aria-label="{{ __('Judo.cm, accueil') }}"><x-logo light /></a>
        <div class="relative">
            <p class="text-4xl leading-tight font-extrabold xl:text-5xl">{{ __('Toute la fédération,') }}<br>{{ __('sur une seule plateforme.') }}</p>
            <p class="mt-5 max-w-lg text-lg text-white/85">{{ __('Licences, clubs, engagements, compétitions et résultats : chaque acteur du judo camerounais retrouve son espace.') }}</p>
            <ul class="mt-8 flex flex-wrap gap-2 text-sm font-semibold">
                @foreach ([__('Fédération'), __('Clubs'), __('Arbitres'), __('Staff technique'), __('Athlètes')] as $audience) <li class="rounded-full bg-white/15 px-4 py-1.5">{{ $audience }}</li> @endforeach
            </ul>
        </div>
        <x-flag class="absolute inset-x-0 bottom-0" />
    </aside>
    <main class="flex min-h-screen items-start justify-center px-5 py-5 sm:py-10 lg:min-h-0 lg:items-center">
        <div class="w-full max-w-md">
            <div class="mb-4 flex items-center justify-between gap-4"><a href="{{ route('home') }}" class="link inline-flex min-h-11 items-center">{{ __('← Retour au site public') }}</a><span class="flex gap-2"><x-language-switcher /><x-theme-toggle /></span></div>
            <div class="relative mb-8 overflow-hidden rounded-3xl bg-linear-to-b from-brand to-brand-dark p-6 pt-14 text-white lg:hidden">
                <svg viewBox="0 0 24 24" class="absolute -top-6 -right-4 size-40 fill-white/10" aria-hidden="true"><path d="m12 1 3 7.5 8 .6-6.1 5.2 2 7.9-6.9-4.3-6.9 4.3 2-7.9L1 9.1l8-.6z" /></svg>
                <x-logo light class="relative" /><x-flag class="absolute inset-x-0 bottom-0" />
            </div>
            {{ $slot }}
        </div>
    </main>
    <x-confirm />
    <x-loader />
</body>
</html>
