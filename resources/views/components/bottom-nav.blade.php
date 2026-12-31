@php
    $links = [['route' => 'dashboard', 'label' => __('Accueil'), 'icon' => 'home', 'pattern' => 'dashboard'], ...App\Services\Identity\Navigation::shortcuts(auth()->user())];
    // Un écran sans raccourci appartient à « Plus ».
    $known = collect($links)->contains(fn ($link) => request()->routeIs($link['pattern']));
@endphp
<nav {{ $attributes->class('fixed inset-x-0 bottom-0 z-20 grid auto-cols-fr grid-flow-col border-t border-line bg-surface/95 px-1 pt-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] backdrop-blur lg:hidden print:hidden') }} aria-label="{{ __('Navigation du téléphone') }}">
    @foreach ([...$links, ['route' => 'menu', 'label' => __('Plus'), 'icon' => 'grid', 'pattern' => $known ? 'menu' : '*']] as $link)
        <a href="{{ route($link['route']) }}" @if (request()->routeIs($link['pattern'])) aria-current="page" @endif
            class="group flex min-h-12 min-w-0 flex-col items-center gap-1 text-xs text-muted aria-[current]:font-bold aria-[current]:text-brand-dark">
            <span class="rounded-full px-4 py-1 transition group-active:bg-soft group-aria-[current]:bg-brand-soft"><x-icon :name="$link['icon']" /></span><span class="max-w-full truncate">{{ $link['label'] }}</span></a>
    @endforeach
</nav>
