@component('layouts.public', ['title' => 'Licence '.$licence->number])
    <article class="mx-auto max-w-xl overflow-hidden rounded-3xl border border-line bg-white print:break-inside-avoid">
        <header class="bg-brand p-6 text-white print:[print-color-adjust:exact]">
            <p class="text-xs font-bold tracking-wider uppercase">Licence {{ Str::lower($licence->function->label()) }} · {{ $licence->season->name }}</p>
            <div class="mt-4 flex items-center gap-4">
                @if ($licence->athlete) <x-athlete-photo :athlete="$licence->athlete" size="size-20 text-2xl" /> @endif
                <div class="min-w-0">
                    <h1 class="text-2xl font-extrabold break-words">{{ $licence->holder_name }}</h1>
                    <p>{{ $licence->club->name }} · {{ $licence->club->city }} · {{ $licence->club->region->name }}</p>
                </div>
            </div>
        </header>
        <x-flag />
        <div class="flex flex-wrap items-center justify-between gap-6 p-6">
            <dl class="space-y-3">
                @foreach (array_filter([
                    'N°' => $licence->number,
                    'Statut' => $licence->currentStatus()->label(),
                    'Poids' => $licence->athlete?->weightCategory?->label,
                    'Grade' => $licence->athlete?->grade->name,
                    "Valable jusqu'au" => $licence->season->ends_on->isoFormat('LL'),
                ]) as $label => $value)
                    <div><dt class="eyebrow">{{ $label }}</dt><dd class="font-semibold">{{ $value }}</dd></div>
                @endforeach
            </dl>
            <figure class="text-center">
                <div role="img" aria-label="QR code de vérification de la licence">{!! $qrCode !!}</div>
                <figcaption class="text-sm text-muted">Scannez pour vérifier</figcaption>
            </figure>
        </div>
    </article>
    <button type="button" onclick="window.print()" class="btn btn-primary mx-auto mt-6 flex w-full max-w-xl print:hidden">Imprimer ou enregistrer en PDF</button>
@endcomponent
