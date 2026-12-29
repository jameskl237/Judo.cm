@component('layouts.app', ['title' => __('Menu')])
    <div class="space-y-5">
        <x-page-header :title="__('Plus')" />
        <a href="{{ route('account') }}" class="card flex items-center gap-4">
            <x-avatar :initials="auth()->user()->initials" size="size-14 text-lg" />
            <span class="min-w-0 flex-1"><span class="block truncate font-bold">{{ auth()->user()->full_name }}</span><span class="block truncate text-sm text-muted">{{ __('Mon compte et sécurité') }}</span></span>
            <x-icon name="chevron" class="text-muted" />
        </a>
        <nav class="grid grid-cols-[repeat(auto-fill,minmax(6.5rem,1fr))] gap-3 sm:grid-cols-4" aria-label="{{ __('Tous les écrans') }}">
            @foreach (collect(App\Services\Identity\Navigation::for(auth()->user()))->flatten(1)->push(['route' => 'notifications', 'label' => __('Notifications'), 'icon' => 'bell'], ['route' => 'judokas', 'label' => __('Judokas'), 'icon' => 'search']) as $link)
                <a href="{{ route($link['route']) }}" class="card flex flex-col items-center gap-2 px-2! text-center text-sm font-semibold">
                    <span class="grid size-11 place-items-center rounded-xl bg-brand-soft text-brand"><x-icon :name="$link['icon']" /></span>{{ $link['label'] }}</a>
            @endforeach
        </nav>
        <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-danger w-full"><x-icon name="logout" />{{ __('Se déconnecter') }}</button></form>
    </div>
@endcomponent
