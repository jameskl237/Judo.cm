@php($total = count($pages) + count($table['pages']))
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- Le navigateur propose ce titre comme nom du fichier PDF. --}}
    <title>{{ $title }}</title>
    <x-theme />
    @fonts
    @vite('resources/css/app.css')
    <style>@page { size: A4 portrait; margin: 0 } body { print-color-adjust: exact; -webkit-print-color-adjust: exact }</style>
</head>
<body class="print:bg-white">
    <div class="mx-auto flex max-w-[210mm] flex-wrap items-center justify-between gap-4 p-4 print:hidden">
        <div><p><strong>{{ $complete ? __('Palmarès officiel') : __('Palmarès provisoire') }}, {{ $total }} {{ $total > 1 ? __('pages') : __('page') }} A4.</strong><br><span class="text-sm text-muted">{{ __('Pour un fichier PDF, choisissez « Enregistrer au format PDF » comme imprimante.') }}</span></p>
            <nav class="mt-2 flex flex-wrap gap-2 text-sm font-semibold" aria-label="{{ __('Délégations') }}">
                @foreach (['regions' => __('Par région'), 'clubs' => __('Par club')] as $value => $label) <a href="{{ $choices[$value] }}" @if (($value === 'clubs') === $clubs) aria-current="page" @endif class="rounded-full border border-line px-3.5 py-2 text-muted aria-[current]:border-brand/40 aria-[current]:bg-brand-soft aria-[current]:text-brand-dark">{{ $label }}</a> @endforeach
            </nav></div>
        <div class="flex gap-3"><x-language-switcher /><x-theme-toggle /><button type="button" onclick="window.print()" class="btn btn-primary"><x-icon name="download" />{{ __('Imprimer ou enregistrer en PDF') }}</button></div>
    </div>
    <div class="overflow-x-auto print:overflow-visible">
        @foreach ($pages as $sheet)
            <x-results-page :$event :badge="$sheet['sex']" :caption="$sheet['age'].' · '.__('Résultats finals')" :page="$loop->iteration" :$total :$qrCode :provisional="! $sheet['complete']">
                <div class="mt-[9mm] grid grid-cols-2 gap-x-[10mm] gap-y-[6mm] px-[3mm]">
                    @foreach ($sheet['cards'] as $card)
                        <table class="w-full table-fixed border-separate border-spacing-0 overflow-hidden rounded-[2.5mm] border-[.35mm] border-black bg-[#a4bccd] text-[3.3mm] font-bold">
                            <caption class="sr-only">{{ $sheet['age'] }}, {{ $sheet['sex'] }}, {{ $card['title'] }}</caption>
                            <colgroup><col class="w-[9mm]"><col><col class="w-[16mm]"></colgroup>
                            <thead><tr><th colspan="3" class="h-[7.5mm] text-center text-[4.6mm] font-extrabold">{{ $card['title'] }}@unless ($card['complete']) <span class="text-[3mm] font-semibold">· {{ __('provisoire') }}</span>@endunless</th></tr></thead>
                            <tbody>
                                @foreach ($card['rows'] as $row)
                                    <tr class="bg-[#c8d6e2] [&>td]:h-[6.2mm] [&>td]:border-t-[.25mm] [&>td]:border-black">
                                        <td class="text-center">{{ $row['place'] }}.</td>
                                        <td class="overflow-hidden border-x-[.25mm] px-[1.2mm] whitespace-nowrap" style="font-size: {{ round(min(3.3, 86 / max(1, mb_strlen($row['name']))), 2) }}mm">{{ $row['name'] }}</td>
                                        <td class="overflow-hidden px-[1.2mm] whitespace-nowrap" style="font-size: {{ round(min(3.3, 19 / max(1, mb_strlen($row['code']))), 2) }}mm">{{ $row['code'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot><tr><td colspan="3" class="h-[3.6mm] border-t-[.25mm] border-black"></td></tr></tfoot>
                        </table>
                    @endforeach
                </div>
            </x-results-page>
        @endforeach
        @foreach ($table['pages'] as $rows)
            <x-results-page :$event :badge="__('Médailles')" :caption="$clubs ? __('Classement des clubs') : __('Classement des régions')" :page="count($pages) + $loop->iteration" :$total :$qrCode :provisional="! $complete">
                <table class="mx-[3mm] mt-[9mm] border-collapse text-[3.4mm] [&_td]:h-[6.4mm] [&_td]:border-[.3mm] [&_td]:border-black [&_td]:px-[1.5mm]">
                    <thead><tr><td colspan="3" class="border-0!"></td>
                        @foreach ([1 => __('1re place'), 2 => __('2e place'), 3 => __('3e place'), 5 => __('5e place'), 7 => __('7e place')] as $label) <th class="h-[6.8mm] w-[20mm] border-[.3mm] border-black bg-[#c5bf87] text-[3.1mm] font-extrabold">{{ $label }}</th> @endforeach
                    </tr></thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr><td class="w-[11mm] bg-[#dfe8fb] text-right font-extrabold">{{ $row['rank'] }}.</td><td class="w-[18mm] bg-[#dfe8fb] text-center font-extrabold whitespace-nowrap">{{ $row['code'] }}</td><td class="bg-[#dfe8fb]">{{ $row['name'] }}</td>
                                @foreach ($row['counts'] as $place => $count) <td @class(['text-center tabular-nums', 'font-extrabold' => $place <= 3])>{{ $count ?: ($place > 3 ? 0 : '') }}</td> @endforeach</tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($loop->last)
                    @php($share = fn (int $count): int => (int) round(100 * $count / max(1, $table['entered'])))
                    <div class="mx-[4mm] mt-[6mm] space-y-[1.8mm] text-[3.3mm]">
                        <p>{{ __('Délégations engagées : :count', ['count' => $table['entered']]) }}</p>
                        <p>{{ __('Délégations classées de la 1re à la 7e place : :count (:share %)', ['count' => $table['placed'], 'share' => $share($table['placed'])]) }}</p>
                        <p>{{ __('Délégations médaillées : :count (:share %)', ['count' => $table['medals'], 'share' => $share($table['medals'])]) }}</p>
                    </div>
                @endif
            </x-results-page>
        @endforeach
    </div>
</body>
</html>
