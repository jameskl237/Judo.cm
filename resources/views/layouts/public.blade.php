<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#007a5e">
    <title>{{ __($title ?? 'Judo.cm') }} · Judo.cm</title>
    @fonts
    @vite('resources/css/app.css')
</head>
<body @class(['min-h-screen', 'pb-24 lg:pb-0' => auth()->check()])>
    <x-flag />
    <header class="border-b border-line bg-white">
        <div class="mx-auto flex max-w-5xl flex-wrap items-center gap-x-5 gap-y-1 px-4 pt-3 sm:px-5 sm:py-4">
            <a href="{{ route('judokas') }}" class="mr-auto" aria-label="{{ __('Judo.cm, rechercher un judoka') }}"><x-logo class="max-sm:text-xl!" /></a>
            <nav class="order-last flex w-full justify-between sm:order-none sm:w-auto sm:gap-5" aria-label="{{ __('Navigation principale') }}">
                @foreach (['search' => __('Rechercher'), 'calendar' => __('Calendrier'), 'judokas' => __('Judokas'), 'rankings' => __('Classement')] as $name => $label)
                    <a href="{{ route($name) }}" @if (request()->routeIs($name, "$name.*")) aria-current="page" @endif
                        class="grid min-h-11 flex-1 place-items-center border-b-2 border-transparent px-1 font-semibold text-muted hover:text-brand aria-[current]:border-brand aria-[current]:text-brand-dark">{{ $label }}</a>
                @endforeach
            </nav>
            <x-language-switcher />
            <a href="{{ route(auth()->check() ? 'dashboard' : 'login') }}" class="btn btn-primary px-3.5!">{{ auth()->check() ? __('Mon espace') : __('Se connecter') }}</a>
        </div>
    </header>
    <main class="mx-auto max-w-5xl px-4 py-6 sm:px-5 sm:py-8">{{ $slot }}</main>
    @auth <x-bottom-nav /> @endauth
</body>
</html>
