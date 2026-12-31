{{-- Toutes les pages d'erreur : celles de Laravel se servent de ce fichier. --}}
@php
    $code = $exception->getStatusCode();
    $text = match (true) {
        $code === 404 => __('Cette page n’existe pas ou n’existe plus.'),
        $code === 403 => __($exception->getMessage() ?: 'Vous n’avez pas accès à cette page.'),
        $code === 419 => __('La page a expiré. Rechargez-la, puis recommencez.'),
        default => __('Une erreur est survenue. Réessayez dans un instant.'),
    };
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#007a5e">
    <title>{{ $code }} · Judo.cm</title>
    <x-theme />
    @fonts
    @vite('resources/css/app.css')
</head>
<body class="flex min-h-screen flex-col">
    <x-flag />
    <header class="flex items-center justify-between gap-4 px-5 py-4"><a href="{{ url('/') }}" aria-label="{{ __('Judo.cm, accueil') }}"><x-logo /></a><x-theme-toggle /></header>
    <main class="m-auto max-w-md px-5 py-10 text-center">
        <p class="text-7xl font-extrabold text-brand">{{ $code }}</p>
        <h1 class="mt-4 text-xl font-bold">{{ $text }}</h1>
        <a href="{{ url('/') }}" class="btn btn-primary mt-8">{{ __('Retour à l’accueil') }}</a>
    </main>
</body>
</html>
