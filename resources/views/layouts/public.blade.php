<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __($title ?? 'Judo.cm') }} · Judo.cm</title>
    @fonts
    @vite('resources/css/app.css')
</head>
<body class="min-h-screen">
    <x-flag />
    <header class="border-b border-line bg-white">
        <div class="mx-auto flex max-w-5xl items-center justify-between gap-x-5 gap-y-2 px-5 py-4 flex-wrap">
            <a href="{{ route('judokas') }}" aria-label="{{ __('Judo.cm, rechercher un judoka') }}"><x-logo /></a>
            <nav class="flex w-full flex-wrap items-center justify-between gap-x-5 gap-y-2 sm:w-auto" aria-label="{{ __('Navigation principale') }}">
            <a href="{{ route('search') }}" class="link">{{ __('Rechercher') }}</a>
            <a href="{{ route('calendar') }}" class="link">{{ __('Calendrier') }}</a>
            <a href="{{ route(auth()->check() ? 'dashboard' : 'login') }}" class="link">{{ auth()->check() ? __('Mon espace') : __('Se connecter') }}</a>
            <x-language-switcher />
            </nav>
        </div>
    </header>
    <main class="mx-auto max-w-5xl px-5 py-8">{{ $slot }}</main>
</body>
</html>
