<div class="space-y-6" wire:poll.15s>
    @assets @vite('resources/js/app.js') @endassets
    <a href="{{ route('calendar.show', $event) }}" class="link">← {{ $event->title }}</a>
    <x-page-header :title="__('Tirages')" :subtitle="$event->title.' · '.$event->dates">
        @if ($hasResults) <a href="{{ route('calendar.results', $event) }}" class="btn btn-light"><x-icon name="medal" />{{ __('Résultats') }}</a> @endif
    </x-page-header>
    @if ($published->count() > 1 || ($published->isNotEmpty() && ! $draw))
        <select wire:model.live="category" aria-label="{{ __('Choisir une catégorie') }}" class="input sm:w-auto">
            @unless ($draw) <option value="{{ $category }}">{{ __('Choisir une catégorie') }}</option> @endunless
            @foreach ($published as $option) <option value="{{ $option->event_category_id }}" @selected($option->event_category_id === $shown)>{{ $option->category->label }}</option> @endforeach
        </select>
    @endif
    @if ($draw)
        <section class="card" wire:key="{{ $draw->id }}">
            <h2 class="text-xl font-extrabold">{{ $draw->category->label }} · {{ count($draw->entrants) }} {{ count($draw->entrants) > 1 ? __('athlètes') : __('athlète') }}</h2>
            <p class="mt-1 mb-6 text-sm text-muted">{{ __(':format · publié le :date', ['format' => $draw->format->label(), 'date' => $draw->published_at->timezone('Africa/Douala')->format(__('d/m/Y à H:i'))]) }}</p>
            <x-draw-bracket :$draw />
            <div class="mt-6 flex flex-wrap items-start gap-3">
                <a href="{{ route('calendar.draws.print', ['event' => $event, 'categories' => [$draw->event_category_id]]) }}" target="_blank" class="btn btn-light"><x-icon name="download" />{{ __('Imprimer cette catégorie') }}</a>
                <a href="{{ route('screens.draw', ['event' => $event, 'categorie' => $draw->event_category_id]) }}" class="btn btn-light"><x-icon name="expand" />{{ __('Tirage animé') }}</a>
                @if ($published->count() > 1)
                    <details wire:ignore.self class="min-w-64 rounded-xl border border-line px-4 py-2.5"><summary class="cursor-pointer font-semibold">{{ __('Imprimer plusieurs catégories') }}</summary>
                        <form method="GET" action="{{ route('calendar.draws.print', $event) }}" target="_blank" class="mt-3 grid gap-2.5">
                            @foreach ($published as $option) <label class="flex items-center gap-3 text-sm"><input type="checkbox" name="categories[]" value="{{ $option->event_category_id }}" checked class="size-5 accent-brand">{{ $option->category->label }}</label> @endforeach
                            <button class="btn btn-primary mt-1">{{ __('Imprimer la sélection') }}</button>
                        </form></details>
                @endif
            </div>
            <details wire:ignore.self class="mt-6 text-sm text-muted"><summary class="cursor-pointer font-semibold">{{ __('Vérifier ce tirage') }}</summary>
                <p class="mt-2 break-all">{{ __('Graine : :seed', ['seed' => $draw->seed]) }}<br>{{ __('Empreinte : :fingerprint', ['fingerprint' => $draw->fingerprint]) }}</p>
                <p class="mt-2">{{ __('La graine redonne toujours ce tableau. L’empreinte change si une seule place change.') }}</p></details>
        </section>
    @else
        <p class="card text-muted">{{ $category !== '' && $published->isNotEmpty() ? __('Le tirage de cette catégorie n’est pas publié, ou il a été retiré.') : __('Aucun tirage publié pour le moment.') }}</p>
    @endif
</div>
