@props(['badge', 'qrCode'])
{{-- Format A6 : 105 × 148 mm. --}}
<article {{ $attributes->class('on-paper flex h-[148mm] w-[105mm] flex-col overflow-hidden bg-white text-center [print-color-adjust:exact]') }}>
    <x-flag />
    <header class="bg-brand-dark px-[7mm] py-[5mm] text-left text-white">
        <x-logo light class="text-xl!" />
        <p class="mt-2 line-clamp-2 font-semibold leading-snug">{{ $badge->event->title }}</p>
        <p class="truncate text-sm text-white/85">{{ $badge->event->city }} · {{ $badge->event->dates }}</p>
    </header>
    <div class="flex min-h-0 flex-1 flex-col items-center justify-between px-[7mm] py-[4mm]">
        @if ($badge->person->photo_url)
            <img src="{{ $badge->person->photo_url }}" alt="" class="h-[34mm] w-[28mm] rounded-xl border border-line object-cover">
        @else
            <span class="grid h-[34mm] w-[28mm] place-items-center rounded-xl bg-brand-soft text-4xl font-extrabold text-brand-dark">{{ $badge->person->initials }}</span>
        @endif
        <div class="w-full"><p class="line-clamp-2 text-2xl leading-tight font-extrabold break-words">{{ $badge->person->full_name }}</p>
            <p class="truncate text-sm text-muted">{{ $badge->structure }}</p>
            @if ($badge->detail) <p class="truncate font-bold">{{ $badge->detail }}</p> @endif</div>
        <div role="img" aria-label="{{ __('QR code de vérification du badge') }}" class="[&>svg]:size-[34mm]">{!! $qrCode !!}</div>
    </div>
    <footer class="{{ $badge->kind->color() }} py-[3mm] text-xl font-extrabold tracking-[.2em] uppercase">{{ $badge->kind->label() }}</footer>
</article>
