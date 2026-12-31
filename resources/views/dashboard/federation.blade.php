@php
    $money = fn (int $amount): string => number_format($amount, 0, ',', ' ');
    $licensed = $byStatus['validated'];
    $total = $byStatus->sum();
    $segments = [
        ['validated', __('Validées'), '#0d7a54'], ['paid', __('À valider'), '#e0b400'], ['requested', __('Paiement attendu'), '#9aa59f'], ['refused', __('Refusées'), '#ce1126'],
    ];
    $offset = 0;
    $max = max(1, $byRegion->max());
@endphp
<div class="space-y-6">
    <x-page-header :title="__('Tableau de bord')" :subtitle="$season ? __('Saison :season', ['season' => $season->name]) : __('Aucune saison ouverte')">
        <a href="{{ route('announcements') }}" class="btn btn-primary"><x-icon name="megaphone" />{{ __('Nouvelle annonce') }}</a>
    </x-page-header>
    <x-guide />
    <div class="grid grid-cols-2 gap-3 sm:gap-5 xl:grid-cols-4">
        <x-stat :label="__('Clubs actifs')" :value="$activeClubs" icon="club" :href="route('clubs')">{{ __('+:new_clubs cette saison', ['new_clubs' => $newClubs]) }}</x-stat>
        <x-stat :label="__('Licenciés')" :value="$money($licensed)" icon="users" tone="blue" :href="route('licences', ['statut' => 'validated'])">{{ __('sur :money :choice', ['money' => $money($athletes), 'choice' => $athletes > 1 ? __('athlètes enregistrés') : __('athlète enregistré')]) }}</x-stat>
        <x-stat :label="__('Licences à valider')" :value="$byStatus['paid']" icon="card" tone="yellow" class="max-xl:order-first" :href="route('licences', ['statut' => 'paid'])">{{ __(':requested en attente de paiement', ['requested' => $byStatus['requested']]) }}</x-stat>
        <x-stat :label="__('Recettes des licences')" :value="$money($revenue)" icon="cash" tone="red" :href="route('payments')">{{ __('FCFA encaissés') }}</x-stat>
    </div>
    <div class="grid gap-5 xl:grid-cols-[1.35fr_1fr]">
        <section class="card">
            <div class="mb-4 flex items-baseline justify-between gap-3"><h2 class="text-lg font-extrabold">{{ __('Licenciés par région') }}</h2><p class="text-sm text-muted">{{ __('Saison en cours') }}</p></div>
            <ul class="gap-x-10 md:columns-2">
                @foreach ($byRegion as $region => $count)
                    <li class="flex break-inside-avoid items-center gap-3 py-2" title="{{ $region }} : {{ $count }}">
                        <span class="w-28 shrink-0 text-sm text-muted">{{ $region }}</span>
                        <span class="h-2.5 flex-1 rounded-full bg-soft" aria-hidden="true"><i class="block h-full rounded-full bg-brand" style="width: {{ round(100 * $count / $max, 1) }}%"></i></span>
                        <strong class="w-10 text-right">{{ $count }}</strong>
                    </li>
                @endforeach
            </ul>
        </section>
        <section class="card">
            <h2 class="mb-4 text-lg font-extrabold">{{ __('Licences par statut') }}</h2>
            <div class="flex flex-wrap items-center gap-6">
                <svg viewBox="0 0 120 120" class="size-36 shrink-0" role="img" aria-label="{{ __('Licences par statut : :total au total, détail à côté', ['total' => $total]) }}">
                    <circle cx="60" cy="60" r="50" fill="none" class="stroke-soft" stroke-width="16" />
                    @foreach ($segments as [$key, $label, $color])
                        @continue(! $byStatus[$key])
                        @php($share = 100 * $byStatus[$key] / $total)
                        {{-- Un léger vide sépare les parts. --}}
                        <circle cx="60" cy="60" r="50" fill="none" stroke="{{ $color }}" stroke-width="16" pathLength="100" transform="rotate(-90 60 60)"
                            stroke-dasharray="{{ round($share < 100 ? max(0.5, $share - 0.7) : 100, 2) }} 100" stroke-dashoffset="{{ round(-$offset, 2) }}"><title>{{ $label }} : {{ $byStatus[$key] }}</title></circle>
                        @php($offset += $share)
                    @endforeach
                    <text x="60" y="62" text-anchor="middle" font-size="24" font-weight="800" class="fill-ink">{{ $total }}</text>
                    <text x="60" y="77" text-anchor="middle" font-size="11" class="fill-muted">{{ $total > 1 ? __('licences') : __('licence') }}</text>
                </svg>
                <ul class="min-w-44 flex-1 text-sm">
                    @foreach ($segments as [$key, $label, $color])
                        <li><a href="{{ route('licences', ['statut' => $key]) }}" class="flex items-center gap-3 py-1.5 hover:underline"><i class="size-3 rounded-sm" style="background: {{ $color }}" aria-hidden="true"></i><span class="flex-1 text-muted">{{ $label }}</span><strong>{{ $byStatus[$key] }}</strong></a></li>
                    @endforeach
                </ul>
            </div>
        </section>
        <section class="card max-xl:order-first">
            <div class="flex items-baseline justify-between gap-3"><h2 class="text-lg font-extrabold">{{ __('À traiter en priorité') }}</h2><a href="{{ route('licences') }}" class="link text-sm">{{ __('Tout voir') }}</a></div>
            <x-licence-queue :licences="$queue" :empty="__('Aucun dossier en attente.')" />
        </section>
        <section class="card">
            <h2 class="mb-3 text-lg font-extrabold">{{ __('Athlètes licenciés par catégorie') }}</h2>
            <ul class="divide-y divide-line">
                @forelse ($byCategory as $category => $count)
                    <li class="flex justify-between py-2.5"><span class="text-muted">{{ __($category) }}</span><strong>{{ $count }}</strong></li>
                @empty
                    <li class="py-6 text-muted">{{ __('Aucun athlète licencié cette saison.') }}</li>
                @endforelse
            </ul>
        </section>
    </div>
</div>
