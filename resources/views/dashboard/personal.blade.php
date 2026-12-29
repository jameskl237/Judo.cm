<div class="space-y-6">
    <x-page-header :title="__('Bonjour :first_name', ['first_name' => $user->first_name])" :subtitle="implode(' · ', array_map(fn ($role) => $role->label(), $user->roles()))" />
    <x-guide />
    <div class="grid items-start gap-5 xl:grid-cols-2">
        <section class="card">
            <h2 class="mb-2 text-lg font-extrabold">{{ __('Mes licences') }}</h2>
            <ul class="divide-y divide-line">
                @forelse ($licences as $licence)
                    <li class="flex flex-wrap items-center gap-3 py-3">
                        <div class="min-w-0 flex-1 basis-52"><p class="font-bold">{{ $licence->function->label() }} · {{ $licence->season->name }}</p><p class="text-sm text-muted">{{ $licence->club->name }}{{ $licence->number ? ' · '.$licence->number : '' }}</p></div>
                        <x-licence-status :status="$licence->currentStatus()" />
                        @if ($licence->card_url) <a href="{{ $licence->card_url }}" target="_blank" class="btn btn-light"><x-icon name="qr" />{{ __('Ma carte') }}</a> @endif
                    </li>
                @empty
                    <li class="py-4 text-muted">{{ __('Aucune licence n\'est liée à ce compte. Les demandes passent par votre club.') }}</li>
                @endforelse
            </ul>
        </section>
        <section class="card">
            <div class="flex items-baseline justify-between gap-3"><h2 class="mb-2 text-lg font-extrabold">{{ __('Dernières notifications') }}</h2><a href="{{ route('notifications') }}" class="link text-sm">{{ __('Tout voir') }}</a></div>
            <ul class="divide-y divide-line">
                @forelse ($notifications as $notification)
                    <li class="py-3"><p class="font-bold">{{ App\Notifications\Phrase::show($notification->data, 'title') }}</p><p class="line-clamp-2 text-sm text-muted">{{ App\Notifications\Phrase::show($notification->data, 'body') }}</p></li>
                @empty
                    <li class="py-4 text-muted">{{ __('Rien de nouveau.') }}</li>
                @endforelse
            </ul>
        </section>
        <a href="{{ route('judokas') }}" class="card flex items-center gap-4 hover:border-brand/40"><span class="grid size-11 place-items-center rounded-xl bg-brand-soft text-brand"><x-icon name="search" /></span><span class="flex-1"><span class="block font-bold">{{ __('Rechercher un judoka') }}</span><span class="text-sm text-muted">{{ __('Fiches publiques des athlètes') }}</span></span><x-icon name="chevron" class="text-muted" /></a>
        @can('verify-licences')
            <a href="{{ route('licences.check') }}" class="card flex items-center gap-4 hover:border-brand/40"><span class="grid size-11 place-items-center rounded-xl bg-brand-soft text-brand"><x-icon name="qr" /></span><span class="flex-1"><span class="block font-bold">{{ __('Vérifier une licence') }}</span><span class="text-sm text-muted">{{ __('Pesée, accréditation ou contrôle sur place') }}</span></span><x-icon name="chevron" class="text-muted" /></a>
        @endcan
    </div>
</div>
