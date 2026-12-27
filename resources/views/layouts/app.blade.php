@php
    $links = [['dashboard', 'Tableau de bord', 'dashboard'], ['account', 'Mon compte', 'account']];
    if (auth()->user()->can('manage-accounts')) {
        array_splice($links, 1, 0, [['accounts', 'Comptes et rôles', 'accounts*']]);
    }
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Tableau de bord' }} · Judo.cm</title>
    @fonts
    @vite('resources/css/app.css')
</head>
<body class="min-h-screen lg:grid lg:grid-cols-[17rem_1fr]">
    <aside class="border-b border-line bg-white p-4 lg:border-r lg:border-b-0 lg:p-6">
        <x-logo />
        <nav class="mt-4 flex gap-1 overflow-x-auto lg:mt-10 lg:flex-col" aria-label="Navigation principale">
            @foreach ($links as [$route, $label, $pattern])
                <a href="{{ route($route) }}" @if (request()->routeIs($pattern)) aria-current="page" @endif
                    class="rounded-xl px-4 py-3 font-medium whitespace-nowrap text-muted hover:bg-paper aria-[current]:bg-brand-soft aria-[current]:font-bold aria-[current]:text-brand-dark">{{ $label }}</a>
            @endforeach
        </nav>
    </aside>
    <div class="min-w-0">
        <x-flag />
        <header class="flex items-center justify-end gap-4 border-b border-line bg-white/60 px-5 py-4 lg:px-10">
            <span class="grid size-11 place-items-center rounded-full bg-brand-soft font-bold text-brand-dark" aria-hidden="true">{{ auth()->user()->initials }}</span>
            <div class="min-w-0 leading-tight">
                <p class="truncate font-bold">{{ auth()->user()->full_name }}</p>
                <p class="truncate text-sm text-muted">{{ auth()->user()->position }}</p>
            </div>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="link text-sm">Se déconnecter</button></form>
        </header>
        <main class="px-5 py-8 lg:px-10">{{ $slot }}</main>
    </div>
</body>
</html>
