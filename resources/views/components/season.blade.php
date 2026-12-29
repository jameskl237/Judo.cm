@props(['season'])
<div {{ $attributes->class('relative overflow-hidden rounded-2xl bg-warm p-4 pl-5 text-sm') }}>
    <span class="absolute inset-y-0 left-0 grid w-1.5 grid-rows-3" aria-hidden="true"><i class="bg-flag-green"></i><i class="bg-flag-red"></i><i class="bg-flag-yellow"></i></span>
    <p class="font-bold">{{ __('Saison :season', ['season' => $season->name]) }}</p>
    <p class="mt-1 text-muted">{{ __('Les licences expirent le :date.', ['date' => $season->ends_on->isoFormat(__('D MMMM YYYY'))]) }}</p>
</div>
