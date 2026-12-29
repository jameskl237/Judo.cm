@component('layouts.app', ['title' => __('Menu')])
    @php
        $groups = App\Services\Identity\Navigation::for(auth()->user());
        $groups[__('Partout')] = [
            ['route' => 'notifications', 'label' => __('Notifications'), 'icon' => 'bell', 'hint' => __('Les décisions et rappels reçus')],
            ['route' => 'calendar', 'label' => __('Calendrier public'), 'icon' => 'calendar', 'hint' => __('Tous les événements publiés')],
            ['route' => 'rankings', 'label' => __('Classement national'), 'icon' => 'medal', 'hint' => __('Les points gagnés, par catégorie')],
            ['route' => 'judokas', 'label' => __('Judokas'), 'icon' => 'search', 'hint' => __('Fiches publiques des athlètes')],
        ];
    @endphp
    <div class="space-y-5">
        <x-page-header :title="__('Plus')" />
        <a href="{{ route('account') }}" class="card flex items-center gap-4 active:bg-paper">
            <x-avatar :initials="auth()->user()->initials" size="size-14 text-lg" />
            <span class="min-w-0 flex-1"><span class="block truncate font-bold">{{ auth()->user()->full_name }}</span><span class="block truncate text-sm text-muted">{{ __('Mon compte et sécurité') }}</span></span>
            <x-icon name="chevron" class="text-muted" />
        </a>
        <x-guide folded />
        <nav class="space-y-5" aria-label="{{ __('Tous les écrans') }}">
            @foreach ($groups as $group => $links)
                <section><h2 class="eyebrow mb-2 px-1">{{ $group }}</h2>
                    <ul class="card divide-y divide-line py-1!">
                        @foreach ($links as $link)
                            <li><a href="{{ route($link['route']) }}" class="flex items-center gap-3.5 py-3 hover:opacity-75">
                                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-brand-soft text-brand"><x-icon :name="$link['icon']" /></span>
                                <span class="min-w-0 flex-1"><span class="block font-bold">{{ $link['label'] }}</span><span class="block text-sm text-muted">{{ $link['hint'] }}</span></span>
                                <x-icon name="chevron" class="text-muted" /></a></li>
                        @endforeach
                    </ul></section>
            @endforeach
        </nav>
        <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-danger w-full"><x-icon name="logout" />{{ __('Se déconnecter') }}</button></form>
    </div>
@endcomponent
