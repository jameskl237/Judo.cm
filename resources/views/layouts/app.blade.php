@php
    $account = auth()->user();
    $groups = App\Services\Identity\Navigation::for($account);
    $season = app(App\Services\Federation\SettingsService::class)->currentSeason();
    $unread = $account->unreadNotifications()->count();
    // Barre du bas sur téléphone : deux raccourcis, le reste dans « Plus ».
    $shortcuts = collect($groups)->flatten(1)->whereNotIn('route', $account->can('manage-licences') ? ['dashboard', 'licences.check'] : ['dashboard'])->take(2);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __($title ?? 'Tableau de bord') }} · Judo.cm</title>
    @fonts
    @vite('resources/css/app.css')
</head>
<body class="min-h-screen lg:grid lg:grid-cols-[17rem_1fr]">
    <aside class="sticky top-0 hidden h-screen flex-col overflow-y-auto border-r border-line bg-white p-5 lg:flex">
        <a href="{{ route('dashboard') }}" aria-label="{{ __('Judo.cm, tableau de bord') }}"><x-logo /></a>
        <nav class="mt-6 flex-1" aria-label="{{ __('Navigation principale') }}">
            @foreach ($groups as $group => $links)
                <p class="eyebrow mt-5 mb-2 px-4">{{ $group }}</p>
                @foreach ($links as $link)
                    <a href="{{ route($link['route']) }}" @if (request()->routeIs($link['pattern'])) aria-current="page" @endif
                        class="flex items-center gap-3 rounded-xl px-4 py-2.5 font-medium text-muted hover:bg-paper aria-[current]:bg-brand-soft aria-[current]:font-bold aria-[current]:text-brand-dark"><x-icon :name="$link['icon']" />{{ $link['label'] }}</a>
                @endforeach
            @endforeach
        </nav>
        @if ($season) <x-season :$season class="mt-6" /> @endif
    </aside>
    <div class="min-w-0 pb-24 lg:pb-0">
        <x-flag />
        <header class="sticky top-0 z-20 flex items-center gap-3 border-b border-line bg-white px-4 py-3 lg:px-8">
            <a href="{{ route('dashboard') }}" class="lg:hidden" aria-label="{{ __('Judo.cm, tableau de bord') }}"><x-logo class="text-xl!" /></a>
            <p class="hidden min-w-0 items-center gap-2 text-sm text-muted lg:flex">{{ $account->isFederal() ? __('Fédération') : __('Mon espace') }} <x-icon name="chevron" class="size-4!" /> <span class="truncate font-semibold text-ink">{{ __($title ?? 'Tableau de bord') }}</span></p>
            <div class="ml-auto flex items-center gap-3">
                @can('manage-athletes')
                    <form action="{{ route('athletes') }}" role="search" class="relative hidden md:block">
                        <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-muted" />
                        <input type="search" name="q" placeholder="{{ __('Rechercher un athlète…') }}" aria-label="{{ __('Rechercher un athlète dans mes fiches') }}" class="input w-64 pl-11">
                    </form>
                @endcan
                <x-language-switcher />
                <a href="{{ route('notifications') }}" class="relative grid size-11 place-items-center rounded-xl border border-line bg-white hover:bg-paper" aria-label="{{ __('Notifications, :unread non lues', ['unread' => $unread]) }}">
                    <x-icon name="bell" />
                    @if ($unread) <span class="absolute -top-1.5 -right-1.5 grid h-5 min-w-5 place-items-center rounded-full bg-flag-red px-1 text-xs font-bold text-white">{{ min($unread, 99) }}</span> @endif
                </a>
                <a href="{{ route('account') }}" class="flex items-center gap-3 rounded-xl" aria-label="{{ __('Mon compte, :full_name', ['full_name' => $account->full_name]) }}">
                    <x-avatar :initials="$account->initials" size="size-11" />
                    <span class="hidden max-w-48 leading-tight xl:block"><span class="block truncate font-bold">{{ $account->full_name }}</span>
                        <span class="block truncate text-sm text-muted">{{ $account->position ?: ($account->roles()[0] ?? null)?->label() }}</span></span>
                </a>
                <form method="POST" action="{{ route('logout') }}" class="hidden lg:block">@csrf
                    <button class="grid size-11 place-items-center rounded-xl border border-line bg-white text-muted hover:bg-paper" aria-label="{{ __('Se déconnecter') }}" title="{{ __('Se déconnecter') }}"><x-icon name="logout" /></button>
                </form>
            </div>
        </header>
        <main class="mx-auto max-w-[96rem] px-4 py-6 lg:px-8 lg:py-8">{{ $slot }}</main>
    </div>
    <nav class="fixed inset-x-0 bottom-0 z-20 grid auto-cols-fr grid-flow-col border-t border-line bg-white px-2 pt-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] lg:hidden" aria-label="{{ __('Navigation du téléphone') }}">
        @foreach ([['route' => 'dashboard', 'label' => __('Accueil'), 'icon' => 'home', 'pattern' => 'dashboard'], ...$shortcuts, ['route' => 'menu', 'label' => __('Plus'), 'icon' => 'grid', 'pattern' => 'menu']] as $link)
            <a href="{{ route($link['route']) }}" @if (request()->routeIs($link['pattern'])) aria-current="page" @endif
                class="group flex min-w-0 flex-col items-center gap-1 text-xs text-muted aria-[current]:font-bold aria-[current]:text-brand-dark">
                <span class="rounded-full px-5 py-1 group-aria-[current]:bg-brand-soft"><x-icon :name="$link['icon']" /></span><span class="max-w-full truncate">{{ $link['label'] }}</span></a>
        @endforeach
    </nav>
</body>
</html>
