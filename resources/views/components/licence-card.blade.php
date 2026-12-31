@props(['licence', 'qrCode', 'ageCategory' => null])
{{--
    Recto et verso de la licence, d'après la carte plastique de la fédération (85,6 × 54 mm).
    Les tailles sont en cqw, le centième de la largeur : la carte est la même sur un téléphone et imprimée.
    Le texte reste en français et en anglais, comme sur la carte.
--}}
@php
    $person = $licence->athlete ?? $licence->user;
    $name = mb_strtoupper($person->last_name.' '.$person->first_name);
    $club = $licence->club;
    $title = 'Licence sportive '.$licence->season->name;
    // « Seniors » se lit « SENIOR » sur une carte.
    $status = mb_strtoupper(trim(App\Notifications\Phrase::label($licence->function).' '.($ageCategory && ! str_contains($ageCategory, ' ') ? rtrim($ageCategory, 's') : $ageCategory)));
    $side = 'relative mx-auto aspect-[856/540] w-full overflow-hidden rounded-[3.6cqw] font-[Verdana,DejaVu_Sans,Geneva,sans-serif] text-[#23252d] shadow-lg [print-color-adjust:exact] print:rounded-none print:shadow-none';
    $words = collect(preg_split('/\s+/', mb_strtoupper($person->last_name)))->concat(preg_split('/\s+/', $person->first_name))->filter()->implode(' > ');
    $fields = array_filter([
        ['Statut', 'Status', $status, 'left-[31.5cqw] top-[28.6cqw]', 'w-[8.8cqw]'],
        $licence->athlete ? ['Sexe', 'Gender', $person->sex->value, 'left-[31.5cqw] top-[35cqw]', 'w-[8.8cqw]'] : null,
        $licence->athlete ? ['Date de naissance', 'Date of birth', $person->birth_date->format('d.m.Y'), 'left-[31.5cqw] top-[41.4cqw]', 'w-[13.4cqw]'] : null,
        $licence->athlete ? ['Grade', 'Rank', mb_strtoupper($person->grade->name), 'left-[67.5cqw] top-[35cqw]', 'w-[13cqw]'] : null,
        ['Expiration', 'Expiry date', $licence->season->ends_on->format('d.m.Y'), 'left-[67.5cqw] top-[41.4cqw]', 'w-[13cqw]'],
    ]);
@endphp
<div {{ $attributes->class('grid gap-6 print:block') }}>
    <div class="[container-type:inline-size]"><section aria-label="{{ __('Recto de la licence') }}" class="{{ $side }} bg-linear-to-b from-[#b7c4ee] to-[#d3dcf8]">
        {{-- Cachet en filigrane. --}}
        <svg viewBox="0 0 100 100" aria-hidden="true" class="absolute top-[25cqw] left-[41cqw] size-[27cqw] text-[#7d93dc]/45"><circle cx="50" cy="50" r="42" fill="none" stroke="currentColor" stroke-width="9"/><circle cx="50" cy="50" r="49" fill="none" stroke="currentColor"/></svg>
        <header class="absolute inset-x-0 top-0 h-[19cqw] bg-linear-to-r from-[#4c5db4] to-[#5a6bc2] text-white">
            {{-- textLength : la même largeur quelle que soit la police de l'appareil. --}}
            <svg viewBox="0 0 770 110" class="absolute top-[2.2cqw] left-[4cqw] w-[75cqw] fill-current" role="img" aria-label="{{ config('federation.name') }}, {{ config('federation.name_en') }}">
                <text x="0" y="50" font-size="50" font-weight="700" textLength="765" lengthAdjust="spacingAndGlyphs">{{ config('federation.name') }}</text>
                <text x="0" y="98" font-size="38" font-weight="700" textLength="610" lengthAdjust="spacingAndGlyphs" fill="#cfd7f8">{{ config('federation.name_en') }}</text></svg>
            <p class="absolute top-[13.4cqw] left-0 flex h-[3.9cqw] items-center text-[2.6cqw] leading-none font-bold">
                @if ($club->acronym) <span class="mr-[1.2cqw] flex h-full items-center bg-white pr-[1.8cqw] pl-[4cqw] text-[3cqw] text-[#2b3a94]">{{ $club->acronym }}</span> @else <span class="w-[4cqw]"></span> @endif
                <span class="max-w-[64cqw] truncate text-[#f7ee3c] uppercase">{{ $club->name }}</span></p>
            <img src="{{ asset('images/federation/logo-carte.png') }}" alt="" class="absolute top-[.8cqw] right-[2.6cqw] w-[15.6cqw]">
            <svg viewBox="0 0 48 12" aria-hidden="true" class="absolute top-[13.4cqw] right-[2.4cqw] w-[16cqw]"><path fill="#007a5e" d="M0 0h16v12H0z"/><path fill="#ce1126" d="M16 0h16v12H16z"/><path fill="#fcd116" d="M32 0h16v12H32zM24 1.6l1.05 3.2h3.4l-2.75 2 1.05 3.2L24 8l-2.75 2 1.05-3.2-2.75-2h3.4z"/></svg>
        </header>
        <div class="absolute top-[21cqw] left-[3.4cqw] h-[24cqw] w-[21.6cqw] overflow-hidden border-[.35cqw] border-[#2b2d3a] bg-[#e7ecfb]">
            @if ($person->photo_url) <img src="{{ $person->photo_url }}" alt="" class="size-full object-cover">
            @else <span class="flex size-full items-center justify-center text-[7cqw] font-bold text-[#5163b8]" aria-hidden="true">{{ $person->initials }}</span> @endif
        </div>
        <div role="img" aria-label="{{ __('QR code de vérification de la licence') }}" class="absolute top-[45.8cqw] left-[5.9cqw] size-[16.6cqw] [&_rect]:fill-transparent [&>svg]:size-full">{!! $qrCode !!}</div>
        <h1 class="absolute top-[20.4cqw] left-[31.5cqw] text-[3.7cqw] leading-none font-bold text-[#c22a35] uppercase">{{ $title }}</h1>
        <p class="absolute top-[24.8cqw] left-[31.5cqw] leading-none font-bold whitespace-nowrap" style="font-size: {{ round(min(3, 66 / (.8 * mb_strlen($name))), 2) }}cqw">{{ $name }}</p>
        <dl>
            @foreach ($fields as [$french, $english, $value, $place, $width])
                <div class="absolute flex items-center gap-[.8cqw] {{ $place }}"><dt class="{{ $width }} shrink-0 text-[2.3cqw] leading-[1.15]">{{ $french }}<span class="block text-[1.8cqw] text-[#4d5474]" lang="en">{{ $english }}</span></dt><dd class="text-[2.4cqw] leading-none font-bold whitespace-nowrap">{{ $value }}</dd></div>
            @endforeach
        </dl>
        <div class="absolute top-[47.4cqw] left-[31.5cqw] w-[31cqw] text-center leading-tight">
            <div class="h-[6.4cqw]">@if (config('federation.signature')) <img src="{{ asset(config('federation.signature')) }}" alt="" class="mx-auto h-full object-contain"> @endif</div>
            <p class="text-[1.75cqw] whitespace-nowrap uppercase">{{ config('federation.president') }}</p><p class="text-[2cqw]">Président / President</p>
        </div>
        <p class="absolute top-[54.3cqw] left-[67.5cqw] text-[2.5cqw] leading-none font-bold whitespace-nowrap">N° {{ $licence->number }}</p>
    </section></div>
    <div class="[container-type:inline-size] print:break-before-page"><section aria-label="{{ __('Verso de la licence') }}" class="{{ $side }} bg-linear-to-br from-[#d3e1fd] to-[#e6f1fe]">
        <div class="absolute inset-x-0 top-[2.4cqw] h-[14.4cqw] bg-linear-to-r from-[#dbe6fe] via-[#b3c3f0] to-[#98a9e2]">
            <div class="absolute inset-0 [background-image:radial-gradient(circle,#6f82cc_24%,transparent_27%)] [background-size:3cqw_3cqw] opacity-40 [mask-image:linear-gradient(to_right,transparent_45%,black)]"></div>
            <p class="absolute top-[2.4cqw] left-[4cqw] leading-none font-bold whitespace-nowrap text-white uppercase [-webkit-text-stroke:.5cqw_#3b4163] [paint-order:stroke_fill]" style="font-size: {{ round(min(5.2, 72 / (.77 * mb_strlen($title))), 2) }}cqw">{{ $title }}</p>
            <p class="absolute top-[9.2cqw] left-[8cqw] text-[3.4cqw] leading-none font-bold text-[#27367f]">N° {{ $licence->number }}</p>
            <div class="absolute top-[.6cqw] right-[7cqw] flex h-[13.2cqw] w-[15cqw] items-center justify-center rounded-[50%] border-[1.5cqw] border-[#2a4fc0] bg-white outline-[.35cqw] outline-[#2a4fc0]"><img src="{{ asset('images/federation/logo-carte.png') }}" alt="" class="w-[9cqw]"></div>
        </div>
        <div class="absolute top-[19.6cqw] left-[4cqw] w-[74cqw] text-justify text-[2.45cqw] leading-[1.38]">
            <p class="text-[#3a4059]">L'utilisation de cette carte est régie par les textes et le règlement intérieur de la {{ config('federation.acronym') }}. Elle est à usage individuel et donne accès à toutes les activités organisées par la {{ config('federation.acronym') }} durant sa période de validité.</p>
            <p class="text-[#c4414f]" lang="en">The use of this card is governed by the texts and internal regulations of the {{ config('federation.name_en') }} ({{ config('federation.acronym') }}). It is for individual use and gives access to all the activities organized by {{ config('federation.acronym') }} during its period of validity.</p>
        </div>
        <img src="{{ asset('images/federation/logo-carte.png') }}" alt="" class="absolute top-[21cqw] right-[2cqw] w-[18cqw]">
        <p class="absolute inset-x-[4cqw] top-[51cqw] text-center leading-none whitespace-nowrap text-[#3a4059]" style="font-size: {{ round(min(2.8, 90 / (.66 * mb_strlen($words))), 2) }}cqw">{{ $words }}</p>
    </section></div>
</div>
