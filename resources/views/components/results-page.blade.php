@props(['event' => null, 'heading' => null, 'detail' => null, 'badge', 'caption', 'page', 'total', 'qrCode', 'provisional' => false])
@php([$heading, $detail] = [$heading ?? $event->title, $detail ?? $event->place.', '.$event->dates])
{{-- Une page du palmarès ou du classement national : en-tête de la fédération, bandeau et badge de ses feuilles de résultats, pied de page. --}}
<section class="on-paper relative mx-auto mb-6 flex h-[296mm] w-[210mm] flex-col overflow-hidden bg-white px-[8mm] pt-[7mm] pb-[5mm] text-black print:mb-0 print:break-after-page print:last:break-after-auto">
    <x-letterhead />
    <div class="mt-[3.5mm] flex h-[16mm] shrink-0 items-center rounded-[3mm] border-[.5mm] border-black bg-[#dcd9b8] pr-[50mm]">
        <div class="w-full px-[3mm] text-center"><h1 class="leading-tight font-extrabold uppercase" style="font-size: {{ min(5.4, 200 / max(1, mb_strlen($heading))) }}mm">{{ $heading }}</h1>
            <p class="mt-[.6mm] text-[3.2mm] font-bold">{{ $detail }}</p></div>
    </div>
    <div class="absolute top-[32.5mm] right-[8mm] flex h-[23mm] w-[47mm] flex-col items-center justify-center rounded-[10mm] border-[.5mm] border-black bg-[#c5bf87] text-center">
        <p class="text-[8.4mm] leading-none font-extrabold">{{ $badge }}</p><p class="mt-[1.2mm] text-[3.4mm] leading-tight font-bold">{{ $caption }}</p>
    </div>
    {{ $slot }}
    @if ($provisional) <p class="pointer-events-none absolute inset-0 flex items-center justify-center text-[32mm] font-extrabold text-flag-red/12"><span class="-rotate-45">{{ __('PROVISOIRE') }}</span></p> @endif
    <footer class="mt-auto flex items-center justify-between gap-[4mm] border-t-[.4mm] border-black pt-[1.2mm] text-[2.8mm] font-bold">
        <span class="flex w-[50mm] items-center gap-[2.5mm]"><span class="size-[11mm] shrink-0 [&_svg]:size-full">{!! $qrCode !!}</span>{{ __('Page :page/:total', ['page' => $page, 'total' => $total]) }}</span>
        <span class="text-[2.3mm] font-semibold">Judo.cm · {{ config('federation.acronym') }}</span>
        <span class="w-[50mm] text-right">{{ now('Africa/Douala')->format(__('d/m/Y à H:i')) }}</span>
    </footer>
</section>
