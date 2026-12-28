@props(['season'])
<div {{ $attributes->class('relative overflow-hidden rounded-2xl bg-warm p-4 pl-5 text-sm') }}>
    <span class="absolute inset-y-0 left-0 grid w-1.5 grid-rows-3" aria-hidden="true"><i class="bg-flag-green"></i><i class="bg-flag-red"></i><i class="bg-flag-yellow"></i></span>
    <p class="font-bold">Saison {{ $season->name }}</p>
    <p class="mt-1 text-muted">Les licences expirent le {{ $season->ends_on->isoFormat('LL') }}.</p>
</div>
