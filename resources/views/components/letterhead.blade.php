{{-- En-tête des documents officiels de la fédération (config/federation.php). --}}
<header {{ $attributes }}>
    <div class="flex h-[21mm] items-center justify-between gap-[4mm]">
        <img src="{{ asset('images/federation/logo.png') }}" alt="" class="h-[19mm] w-[27mm] object-contain">
        <div class="text-center">
            <p class="text-[5.4mm] leading-tight font-extrabold text-[#0b1fae] uppercase">{{ config('federation.name') }}</p>
            <p class="text-[3.2mm] font-semibold text-[#0b1fae] italic">{{ config('federation.name_en') }}</p>
            <p class="mt-[1mm] text-[2.5mm] leading-snug">{{ implode(' · ', config('federation.emails')) }}<br>{{ config('federation.address') }} · {{ config('federation.phone') }} · {{ config('federation.website') }}</p>
        </div>
        <img src="{{ asset('images/federation/banner.jpg') }}" alt="" class="h-[20mm] w-[26mm] object-contain">
    </div>
    <x-flag class="mt-[1.5mm] h-[1.2mm]!" />
</header>
