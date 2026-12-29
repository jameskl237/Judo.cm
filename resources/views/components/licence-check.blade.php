@props(['licence'])
@php($valid = $licence?->currentStatus() === App\Enums\LicenceStatus::Validated)
<article @class(['overflow-hidden rounded-3xl border-2 bg-white', 'border-brand' => $valid, 'border-flag-red' => ! $valid])>
    <header @class(['p-5', 'bg-brand-soft text-brand-dark' => $valid, 'bg-red-50 text-flag-red' => ! $valid])>
        <p class="text-2xl font-extrabold">{{ $valid ? __('Licence valide') : ($licence ? __('Licence :lower', ['lower' => Str::lower($licence->currentStatus()->label())]) : __('Licence non reconnue')) }}</p>
        <p class="mt-1 text-sm">{{ __('Vérifiée le :date', ['date' => now('Africa/Douala')->format(__('d/m/Y à H:i'))]) }}</p>
    </header>
    @if ($licence)
        <div class="flex flex-wrap items-start gap-5 p-5">
            @if ($licence->athlete) <x-athlete-photo :athlete="$licence->athlete" public size="size-20 text-2xl" /> @endif
            <dl class="min-w-0 flex-1 divide-y divide-line">
                @foreach ([
                    __('Titulaire') => $licence->holder_name,
                    __('Club') => $licence->club->name.' · '.$licence->club->region->name,
                    __('Type') => collect([$licence->function->label(), $licence->athlete?->weightCategory?->label])->filter()->implode(' · '),
                    'N°' => $licence->number,
                    __('Valable jusqu\'au') => $licence->season->ends_on->isoFormat(__('D MMMM YYYY')),
                ] as $label => $value)
                    <div class="flex justify-between gap-4 py-3"><dt class="text-muted">{{ $label }}</dt><dd class="min-w-0 text-right font-semibold break-words">{{ $value }}</dd></div>
                @endforeach
            </dl>
        </div>
    @else
        <p class="p-5">{{ $slot }}</p>
    @endif
</article>
