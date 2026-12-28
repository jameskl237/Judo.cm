@props(['date'])
<span class="grid size-14 shrink-0 content-center justify-items-center rounded-xl bg-brand-soft text-brand-dark"><span class="text-xl leading-none font-extrabold">{{ $date->format('d') }}</span><span class="text-xs font-bold uppercase">{{ $date->isoFormat('MMM') }}</span></span>
