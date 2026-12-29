@props(['folded' => false])
{{-- Les premiers pas selon le rôle. Sur l'accueil on peut masquer le guide ; il reste dans « Plus ». --}}
@php
    $account = auth()->user();
    $steps = match (true) {
        $account->can('manage-clubs') => [
            ['clubs', __('Enregistrez les clubs'), __('Chaque club a un responsable, qui reçoit une invitation.')],
            ['licences', __('Validez les licences'), __('Le club demande et paie ; vous contrôlez le dossier, puis vous validez.')],
            ['events', __('Organisez les événements'), __('Publiez, recevez les engagements, puis préparez la pesée et les combats.')],
        ],
        $account->can('manage-licences') => [
            ['athletes', __('Ajoutez vos athlètes'), __('Une fiche par judoka, avec sa photo, son grade et son poids.')],
            ['licences', __('Demandez leur licence'), __('Payez par Mobile Money ; la fédération valide ensuite.')],
            ['events', __('Engagez-les en compétition'), __('Il faut une licence validée. Payez les frais avant la date limite.')],
        ],
        default => array_values(array_filter([
            $account->can('view-designations') ? ['designations', __('Consultez vos désignations'), __('Les événements où la fédération compte sur vous.')] : null,
            $account->can('verify-licences') ? ['licences.check', __('Vérifiez une licence'), __('Saisissez son numéro pour savoir si elle est valable.')] : null,
            $account->can('own-athlete') ? ['my-athlete', __('Complétez votre fiche'), __('Ajoutez une photo nette : elle figure sur votre carte.')] : null,
            ['calendar', __('Suivez les événements'), __('Dates, lieux, engagés et tirages, ouverts à tous.')],
            ['notifications', __('Lisez vos notifications'), __('Chaque décision qui vous concerne arrive ici.')],
        ])),
    };
@endphp
<details {{ $attributes->class('card group') }} @if (! $folded) open x-cloak x-data="{ hidden: localStorage.getItem('guide-{{ $account->id }}') === 'hidden' }" x-show="! hidden" @endif>
    <summary class="flex cursor-pointer list-none items-center gap-3 [&::-webkit-details-marker]:hidden">
        <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-warm text-warm-ink"><x-icon name="help" /></span>
        <span class="min-w-0 flex-1"><span class="block font-extrabold">{{ __('Comment ça marche') }}</span><span class="block text-sm text-muted">{{ __('L\'essentiel en :count étapes', ['count' => count($steps)]) }}</span></span>
        <x-icon name="chevron" class="text-muted transition group-open:rotate-90" />
    </summary>
    <ol class="mt-3 grid gap-x-5 lg:grid-cols-3">
        @foreach ($steps as [$route, $title, $text])
            <li><a href="{{ route($route) }}" class="flex items-start gap-3 rounded-xl py-2.5 hover:opacity-75">
                <span class="mx-2 grid size-7 shrink-0 place-items-center rounded-full bg-brand text-sm font-bold text-white" aria-hidden="true">{{ $loop->iteration }}</span>
                <span class="min-w-0"><span class="block font-bold">{{ $title }}</span><span class="block text-sm text-muted">{{ $text }}</span></span></a></li>
        @endforeach
    </ol>
    @if (! $folded)
        <button type="button" x-on:click="localStorage.setItem('guide-{{ $account->id }}', 'hidden'); hidden = true" class="btn btn-light mt-3 w-full sm:w-auto">{{ __('J\'ai compris') }}</button>
    @endif
</details>
