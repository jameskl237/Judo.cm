@php($total = $sheets->sum(fn ($sheet) => count($sheet['pages'])))
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- Le navigateur propose ce titre comme nom du fichier PDF. --}}
    <title>{{ $title }}</title>
    @fonts
    @vite('resources/css/app.css')
    <style>@page { size: A4 portrait; margin: 0 } body { print-color-adjust: exact; -webkit-print-color-adjust: exact }</style>
</head>
<body class="print:bg-white">
    <div class="mx-auto flex max-w-[210mm] flex-wrap items-center justify-between gap-4 p-4 print:hidden">
        <p><strong>{{ $sheets->count() }} {{ $sheets->count() > 1 ? 'catégories' : 'catégorie' }}, {{ $total }} {{ $total > 1 ? 'pages' : 'page' }} A4.</strong><br><span class="text-sm text-muted">Pour un fichier PDF, choisissez « Enregistrer au format PDF » comme imprimante.</span></p>
        <button type="button" onclick="window.print()" class="btn btn-primary"><x-icon name="download" />Imprimer ou enregistrer en PDF</button>
    </div>
    <div class="overflow-x-auto print:overflow-visible">
    @php($page = 0)
    @foreach ($sheets as ['draw' => $draw, 'pages' => $pages, 'qrCode' => $qrCode])
        @foreach ($pages as $i => $svg)
            <section class="relative mx-auto mb-6 flex h-[296mm] w-[210mm] flex-col overflow-hidden bg-white px-[8mm] pt-[7mm] pb-[5mm] text-black print:mb-0 print:break-after-page print:last:break-after-auto">
                <x-letterhead />
                <div class="mt-[2.5mm] flex h-[17mm] shrink-0 items-center rounded-[1mm] border-[.4mm] border-black pr-[60mm] shadow-[.8mm_.8mm_0_#bbb]">
                    <div class="w-full px-[3mm] text-center"><h1 @class(['leading-tight font-extrabold', 'text-[5mm]' => mb_strlen($event->title) <= 42, 'text-[3.8mm]' => mb_strlen($event->title) > 42])>{{ $event->title }}</h1>
                        <p class="mt-[.8mm] text-[3.2mm] font-semibold">{{ $event->place }}, {{ $event->dates }}</p></div>
                </div>
                <div class="absolute top-[31.5mm] right-[8mm] flex h-[23mm] w-[56mm] flex-col items-center justify-center rounded-[50%] border-[.5mm] border-black bg-gradient-to-br from-white to-neutral-300 shadow-[.8mm_.8mm_0_#bbb]">
                    <p class="text-[8mm] leading-none font-extrabold">{{ $draw->category->is_over ? '+' : '−' }}{{ $draw->category->limit_kg }} kg</p>
                    <p class="mt-[1mm] text-[3mm] font-bold">{{ $draw->category->age_name }} · {{ $draw->category->sex === App\Enums\Sex::Male ? 'Hommes' : 'Femmes' }}</p>
                    <p class="text-[3mm] font-bold">{{ count($draw->entrants) }} judoka{{ count($draw->entrants) > 1 ? 's' : '' }}</p>
                </div>
                <svg viewBox="0 0 {{ App\Services\Competition\DrawSheet::WIDTH }} {{ App\Services\Competition\DrawSheet::HEIGHT }}" class="mt-[5mm] w-[194mm] shrink-0 font-sans" role="img" aria-label="Tirage {{ $draw->category->label }}">{!! $svg !!}</svg>
                @if ($draw->status !== App\Enums\DrawStatus::Published)
                    <p class="pointer-events-none absolute inset-0 flex items-center justify-center text-[34mm] font-extrabold text-flag-red/12"><span class="-rotate-45">BROUILLON</span></p>
                @endif
                <footer class="mt-auto flex items-end justify-between gap-[4mm] border-t-[.4mm] border-black pt-[1.2mm] text-[2.3mm] leading-snug">
                    @if ($qrCode) <div class="size-[11mm] shrink-0 [&_svg]:size-full">{!! $qrCode !!}</div> @endif
                    <p class="flex-1">{{ $draw->format->label() }} · {{ $draw->published_at ? 'publié le '.$draw->published_at->timezone('Africa/Douala')->format('d/m/Y à H:i') : 'brouillon non publié' }}<br>Graine {{ $draw->seed }}@if ($draw->fingerprint)<br>Empreinte {{ $draw->fingerprint }}@endif</p>
                    <p class="shrink-0 text-right">{{ count($pages) > 1 ? 'Feuille '.($i + 1).' sur '.count($pages).' · ' : '' }}page {{ ++$page }} sur {{ $total }}<br>Imprimé le {{ now('Africa/Douala')->format('d/m/Y à H:i') }} · Judo.cm</p>
                </footer>
            </section>
        @endforeach
    @endforeach
    </div>
</body>
</html>
