<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- Le navigateur propose ce titre comme nom du fichier PDF. --}}
    <title>{{ __('Licence :number', ['number' => $licence->number]) }} · {{ $licence->holder_name }}</title>
    <x-theme />
    @fonts
    @vite('resources/css/app.css')
    {{-- Une page par face, au format d'une carte plastique. --}}
    <style>@page { size: 85.6mm 54mm; margin: 0 }</style>
</head>
<body class="print:bg-white">
    <main class="mx-auto max-w-2xl p-4 sm:py-8 print:m-0 print:w-[85.6mm] print:p-0">
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3 print:hidden"><a href="{{ route('dashboard') }}" class="link">{{ __('← Mon espace') }}</a><x-language-switcher /><x-theme-toggle /></div>
        @if ($licence->currentStatus() !== App\Enums\LicenceStatus::Validated) <p class="mb-5 rounded-xl bg-rose p-4 font-semibold text-rose-ink print:hidden">{{ __('Licence :lower', ['lower' => Str::lower($licence->currentStatus()->label())]) }}</p> @endif
        <x-licence-card :$licence :$qrCode :$ageCategory />
        <div class="mt-6 grid gap-2 print:hidden"><button type="button" onclick="window.print()" class="btn btn-primary w-full"><x-icon name="download" />{{ __('Imprimer ou enregistrer en PDF') }}</button>
            <p class="text-center text-sm text-muted">{{ __('Deux pages au format d’une carte : le recto, puis le verso.') }}</p></div>
    </main>
</body>
</html>
