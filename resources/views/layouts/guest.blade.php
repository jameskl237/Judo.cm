<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>{{ $title ?? 'Connexion' }} · Judo.cm</title>
    @fonts
    @vite('resources/css/app.css')
</head>
<body class="min-h-screen lg:grid lg:grid-cols-2 lg:p-6">
    <aside class="relative hidden flex-col justify-between overflow-hidden rounded-3xl bg-linear-to-b from-brand to-brand-dark p-12 text-white lg:flex">
        <svg viewBox="0 0 24 24" class="absolute -top-10 -right-10 size-96 fill-white/10" aria-hidden="true"><path d="m12 1 3 7.5 8 .6-6.100 5.200 2 7.900L12 17.900 5.100 22.200l2-7.900L1 9.100l8-.6z" /></svg>
        <x-logo light class="relative" />
        <div class="relative">
            <p class="text-4xl leading-tight font-extrabold xl:text-5xl">Toute la fédération,<br>sur une seule plateforme.</p>
            <p class="mt-5 max-w-lg text-lg text-white/85">Licences, clubs, engagements, compétitions et résultats : chaque acteur du judo camerounais retrouve son espace.</p>
        </div>
        <x-flag class="absolute inset-x-0 bottom-0" />
    </aside>
    <main class="flex min-h-screen items-center justify-center px-5 py-10 lg:min-h-0">
        <div class="w-full max-w-md">
            <x-logo class="mb-10 lg:hidden" />
            {{ $slot }}
        </div>
    </main>
</body>
</html>
