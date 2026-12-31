@php($total = $pages->count())
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- Le navigateur propose ce titre comme nom du fichier PDF. --}}
    <title>{{ $heading }} - {{ str_replace('/', '-', $detail) }}</title>
    <x-theme />
    @fonts
    @vite('resources/css/app.css')
    <style>@page { size: A4 portrait; margin: 0 } body { print-color-adjust: exact; -webkit-print-color-adjust: exact }</style>
</head>
<body class="print:bg-white">
    <div class="mx-auto flex max-w-[210mm] flex-wrap items-center justify-between gap-4 p-4 print:hidden">
        <p><strong>{{ $heading }}, {{ $total }} {{ $total > 1 ? __('pages') : __('page') }} A4.</strong><br><span class="text-sm text-muted">{{ __('Pour un fichier PDF, choisissez « Enregistrer au format PDF » comme imprimante.') }}</span></p>
        <div class="flex gap-3"><x-language-switcher /><x-theme-toggle /><button type="button" onclick="window.print()" class="btn btn-primary"><x-icon name="download" />{{ __('Imprimer ou enregistrer en PDF') }}</button></div>
    </div>
    @php($fit = fn (string $text, float $width): string => 'font-size: '.round(min(3.3, $width / max(1, mb_strlen($text))), 2).'mm')
    <div class="overflow-x-auto print:overflow-visible">
        @foreach ($pages as $rows)
            <x-results-page :$heading :$detail :$badge :$caption :page="$loop->iteration" :$total :$qrCode>
                <table class="mx-[3mm] mt-[9mm] table-fixed border-collapse text-[3.3mm] [&_td]:h-[6.4mm] [&_td]:overflow-hidden [&_td]:border-[.3mm] [&_td]:border-black [&_td]:px-[1.5mm] [&_td]:whitespace-nowrap [&_th]:h-[6.8mm] [&_th]:border-[.3mm] [&_th]:border-black [&_th]:bg-[#c5bf87] [&_th]:text-[3.1mm] [&_th]:font-extrabold">
                    <caption class="sr-only">{{ $heading }}, {{ $detail }}</caption>
                    <thead><tr><th scope="col" class="w-[12mm]">{{ __('Rang') }}</th>
                        @if ($view === 'athletes') <th scope="col">{{ __('Athlète') }}</th><th scope="col" class="w-[50mm]">{{ __('Club') }}</th><th scope="col" class="w-[25mm]">{{ __('Région') }}</th>
                        @else <th scope="col">{{ $view === 'clubs' ? __('Club') : __('Région') }}</th> @endif
                        @foreach ([__('Or'), __('Argent'), __('Bronze')] as $label) <th scope="col" @class([$view === 'athletes' ? 'w-[13mm] text-[2.7mm]!' : 'w-[20mm]'])>{{ $label }}</th> @endforeach
                        <th scope="col" @class([$view === 'athletes' ? 'w-[15mm]' : 'w-[20mm]'])>{{ $view === 'athletes' ? __('Points') : __('Total') }}</th></tr></thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php($medals = $row['medals'] ?? $row['counts'])
                            <tr class="even:bg-[#eef2fb]"><td class="bg-[#dfe8fb] text-center font-extrabold tabular-nums">{{ $row['rank'] }}</td>
                                @if ($view === 'athletes')
                                    @php($athlete = $row['athlete'])
                                    <td class="font-bold" style="{{ $fit($athlete->full_name, 98) }}">{{ $athlete->full_name }}</td><td style="{{ $fit($athlete->club->name, 85) }}">{{ $athlete->club->name }}</td><td style="{{ $fit($athlete->club->region->name, 40) }}">{{ $athlete->club->region->name }}</td>
                                @else <td class="font-bold" style="{{ $fit($row['name'], 160) }}">{{ $row['name'] }}</td> @endif
                                @foreach ([1, 2, 3] as $place) <td class="text-center tabular-nums">{{ $medals[$place] ?: '' }}</td> @endforeach
                                <td class="text-center font-extrabold tabular-nums">{{ $view === 'athletes' ? $row['points'] : $medals[1] + $medals[2] + $medals[3] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($loop->last) <p class="mx-[3mm] mt-[3mm] text-[2.8mm]">{{ $view === 'athletes' ? __('À égalité de points, les médailles départagent : l’or, puis l’argent, puis le bronze.') : __('L’or compte d’abord, puis l’argent, puis le bronze. À égalité, les 5es et 7es places départagent.') }}</p> @endif
            </x-results-page>
        @endforeach
    </div>
</body>
</html>
