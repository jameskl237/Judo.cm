@php($visitor = App\Services\Identity\Navigation::visitor())
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#007a5e">
    <title>{{ __($title ?? 'Judo.cm') }} · Judo.cm</title>
    <x-theme />
    @fonts
    @vite('resources/css/app.css')
</head>
<body @class(['min-h-screen', 'pb-24 lg:pb-0' => auth()->check()])>
    <x-flag />
    <header class="border-b border-line bg-surface">
        <div class="mx-auto flex max-w-5xl flex-wrap items-center xl:max-w-7xl gap-x-2 gap-y-1 px-4 sm:gap-x-4 pt-3 sm:px-5 sm:py-4">
            <a href="{{ route('home') }}" class="mr-auto" aria-label="{{ __('Judo.cm, accueil') }}"><x-logo class="max-sm:text-xl!" /></a>
            <nav class="strip order-last flex w-full justify-between xl:order-none xl:w-auto xl:gap-1.5 2xl:gap-3" x-data x-init="$el.scrollLeft = ($el.querySelector('[aria-current]')?.offsetLeft ?? 0) - 48" aria-label="{{ __('Navigation principale') }}">
                @foreach ($visitor as ['route' => $name, 'label' => $label])
                    <a href="{{ route($name) }}" @if (request()->routeIs($name, "$name.*")) aria-current="page" @endif
                        class="grid min-h-11 flex-1 place-items-center border-b-2 border-transparent px-1 text-sm font-semibold whitespace-nowrap sm:text-base text-muted hover:text-brand aria-[current]:border-brand aria-[current]:text-brand-dark">{{ $label }}</a>
                @endforeach
            </nav>
            <a href="{{ route('search') }}" @if (request()->routeIs('search')) aria-current="page" @endif class="grid size-11 place-items-center rounded-xl border border-line bg-surface hover:bg-paper aria-[current]:border-brand aria-[current]:text-brand-dark" aria-label="{{ __('Rechercher') }}" title="{{ __('Rechercher') }}"><x-icon name="search" /></a>
            <x-language-switcher /><x-theme-toggle />
            <a href="{{ route(auth()->check() ? 'dashboard' : 'login') }}" class="btn btn-primary min-h-11 px-3! sm:px-3.5!"><x-icon name="user" class="sm:hidden" /><span class="max-sm:sr-only">{{ auth()->check() ? __('Mon espace') : __('Se connecter') }}</span></a>
        </div>
    </header>
    <main class="mx-auto max-w-5xl px-4 py-6 sm:px-5 sm:py-8">{{ $slot }}</main>
    <footer class="border-t border-line bg-surface print:hidden"><nav class="mx-auto flex max-w-5xl flex-wrap gap-x-5 px-4 py-4 text-sm font-semibold text-muted sm:px-5" aria-label="{{ __('Pages du site') }}">
        @foreach ([['route' => 'home', 'label' => __('Accueil')], ...$visitor] as $link) <a href="{{ route($link['route']) }}" class="grid min-h-11 place-items-center hover:text-brand">{{ $link['label'] }}</a> @endforeach
    </nav></footer>
    @auth <x-bottom-nav /> @endauth
    @if (auth()->user()?->followedAthletes()->exists()) <livewire:identity.alerts /> @endif
    <x-confirm />
    <x-loader />
</body>
</html>
