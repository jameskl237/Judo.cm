<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Badges · :title', ['title' => $event->title]) }}</title>
    <x-theme />
    @fonts
    @vite('resources/css/app.css')
    <style>@page { size: A4 portrait; margin: 0 }</style>
</head>
<body class="print:bg-white">
    <div class="mx-auto flex max-w-[210mm] flex-wrap items-center justify-between gap-4 p-4 print:hidden">
        <p><strong>{{ $badges->count() }} {{ $badges->count() > 1 ? __('badges') : __('badge') }}</strong> {{ __('· quatre par feuille A4. Imprimez à 100 %, sans marges, puis coupez.') }}</p>
        <div class="flex gap-3"><x-language-switcher /><x-theme-toggle /><button type="button" onclick="window.print()" class="btn btn-primary">{{ __('Imprimer ou enregistrer en PDF') }}</button></div>
    </div>
    @foreach ($badges->chunk(4) as $sheet)
        <section class="on-paper mx-auto mb-6 grid h-[296mm] w-[210mm] grid-cols-2 content-start bg-white print:mb-0 print:break-after-page print:last:break-after-auto">
            @foreach ($sheet as $badge) <x-event-badge :$badge :qr-code="$accreditations->qrCode($badge)" class="outline outline-dashed outline-line" /> @endforeach
        </section>
    @endforeach
</body>
</html>
