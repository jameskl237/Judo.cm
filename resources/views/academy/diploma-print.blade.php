@php($first = $diplomas->first())
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- Le navigateur propose ce titre comme nom du fichier PDF. --}}
    <title>{{ $diplomas->count() === 1 ? __('Diplôme :number · :name', ['number' => $first->number, 'name' => $first->candidate->entry->person_name]) : __('Diplômes · :grade · :title', ['grade' => __($first->grade->name), 'title' => $first->candidate->entry->event->title]) }}</title>
    <x-theme />
    @fonts
    @vite('resources/css/app.css')
    <style>@page { size: A4 landscape; margin: 0 } body { print-color-adjust: exact; -webkit-print-color-adjust: exact }</style>
</head>
<body class="print:bg-white">
    <div class="mx-auto flex max-w-[297mm] flex-wrap items-center justify-between gap-4 p-4 print:hidden">
        <p class="text-sm text-muted">{{ __('Pour un fichier PDF, choisissez « Enregistrer au format PDF » comme imprimante.') }}</p>
        <div class="flex gap-3"><x-language-switcher /><x-theme-toggle /><button type="button" onclick="window.print()" class="btn btn-primary"><x-icon name="download" />{{ __('Imprimer ou enregistrer en PDF') }}</button></div>
    </div>
    <div class="overflow-x-auto print:overflow-visible">
        @foreach ($diplomas as $diploma)
            @php([$entry, $event] = [$diploma->candidate->entry, $diploma->candidate->entry->event])
            <section class="on-paper mx-auto mb-6 h-[209mm] w-[297mm] bg-white p-[8mm] text-black print:mb-0 print:break-after-page print:last:break-after-auto">
                <div class="flex h-full flex-col border-[1mm] border-double border-[#0b1fae] px-[12mm] pt-[6mm] pb-[7mm]">
                    <x-letterhead />
                    <div class="flex flex-1 flex-col items-center justify-center text-center">
                        <h1 class="text-[13mm] leading-none font-extrabold tracking-[.6mm] uppercase">{{ __('Diplôme de grade') }}</h1>
                        <p class="mt-[7mm] text-[4.4mm]">{{ __('La fédération certifie que') }}</p>
                        <p class="mt-[2.5mm] leading-tight font-extrabold text-[#0b1fae]" style="font-size: {{ min(11, 400 / max(1, mb_strlen($entry->person_name))) }}mm">{{ $entry->person_name }}</p>
                        <p class="mt-[1.5mm] text-[4mm]">{{ $entry->club->name }} · {{ $entry->club->region->name }}</p>
                        <p class="mt-[6mm] text-[4.4mm]">{{ __('a obtenu le grade de') }}</p>
                        <p class="mt-[1.5mm] text-[12mm] leading-tight font-extrabold">{{ __($diploma->grade->name) }}</p>
                        <p class="mt-[3mm] max-w-[220mm] text-[4mm]">{{ __('au passage « :title », :place, :dates.', ['title' => $event->title, 'place' => $event->place, 'dates' => $event->dates]) }}</p>
                    </div>
                    <div class="grid grid-cols-[1fr_auto_1fr] items-end gap-[8mm] text-center text-[3.6mm] font-semibold">
                        <p class="border-t-[.3mm] border-black pt-[1.5mm]">{{ __('Le directeur technique national') }}</p>
                        <div><span class="mx-auto block size-[27mm] [&_svg]:size-full">{!! $service->qrCode($diploma) !!}</span><p class="text-[3.2mm] font-extrabold">N° {{ $diploma->number }}</p><p class="text-[2.6mm] font-normal">{{ __('Scannez pour vérifier') }}</p></div>
                        <p class="border-t-[.3mm] border-black pt-[1.5mm]">{{ __('Le président de la fédération') }}</p>
                    </div>
                </div>
            </section>
        @endforeach
    </div>
</body>
</html>
