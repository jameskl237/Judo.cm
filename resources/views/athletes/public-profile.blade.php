<div class="space-y-6">
    <a href="{{ route('judokas') }}" class="link">{{ __('← Tous les judokas') }}</a>
    <section class="card">
        <div class="flex items-center gap-5">
            <x-athlete-photo :$athlete public size="size-24 text-3xl" />
            <div class="min-w-0">
                <h1 class="text-3xl font-extrabold break-words">{{ $athlete->full_name }}</h1>
                <p class="mt-1 text-muted">{{ $athlete->club->name }} · {{ $athlete->club->region->name }}</p>
            </div>
        </div>
        <dl class="mt-6 grid gap-5 border-t border-line pt-6 sm:grid-cols-3">
            @foreach ([
                __('Grade') => __(':grade · ceinture :lower', ['grade' => __($athlete->grade->name), 'lower' => Str::lower(__($athlete->grade->belt))]),
                __('Catégorie d\'âge') => __($ageCategory?->name),
                __('Catégorie de poids') => $athlete->weightCategory ? $athlete->sex->label().' '.$athlete->weightCategory->label : $athlete->sex->label(),
            ] as $label => $value)
                <div><dt class="eyebrow">{{ $label }}</dt><dd class="mt-1 font-semibold">{{ $value ?? '—' }}</dd></div>
            @endforeach
        </dl>
    </section>
    <section class="card">
        <h2 class="text-xl font-extrabold">{{ __('Palmarès, classement et derniers combats') }}</h2>
        <p class="mt-2 text-muted">{{ __('Aucun résultat enregistré pour le moment.') }}</p>
    </section>
</div>
