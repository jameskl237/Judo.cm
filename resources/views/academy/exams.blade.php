<div class="max-w-4xl space-y-6">
    <x-page-header :title="__('Passages de DAN')" :subtitle="__('Les conditions de chaque DAN, les inscriptions et les dossiers.')" />
    @if ($exams->isEmpty()) <p class="card text-center text-muted">{{ __('Aucun passage de DAN à venir. La fédération les crée dans les événements.') }}</p>
    @else
        <ul class="grid gap-3">
            @foreach ($exams as ['event' => $event, 'grades' => $grades])
                <li wire:key="{{ $event->id }}" class="card relative hover:border-brand">
                    <a href="{{ route('dan.show', $event) }}" class="text-lg font-extrabold after:absolute after:inset-0">{{ $event->title }}</a>
                    <p class="mt-1 text-sm text-muted">{{ $event->dates }} · {{ $event->place }}</p>
                    <p class="mt-3 flex flex-wrap gap-2">
                        @forelse ($grades as $exam) <x-badge :dot="false" tone="green">{{ __($exam->grade->name) }}</x-badge> @empty <x-badge tone="yellow">{{ __('Conditions à venir') }}</x-badge> @endforelse
                        @if ($event->acceptsEntries()) <x-badge tone="blue">{{ __('Inscriptions jusqu’au :date', ['date' => $event->entry_deadline->isoFormat(__('D MMMM YYYY'))]) }}</x-badge> @else <x-badge>{{ __('Inscriptions fermées') }}</x-badge> @endif</p>
                </li>
            @endforeach
        </ul>
    @endif
    @if ($past->isNotEmpty())
        <section class="card" aria-labelledby="past-title"><h2 id="past-title" class="text-lg font-extrabold">{{ __('Passages terminés') }}</h2>
            <ul class="mt-2 divide-y divide-line">@foreach ($past as $event) <li wire:key="{{ $event->id }}" class="flex flex-wrap justify-between gap-x-4 py-3"><a href="{{ route('dan.show', $event) }}" class="font-semibold hover:underline">{{ $event->title }}</a><span class="text-muted">{{ $event->dates }}</span></li> @endforeach</ul></section>
    @endif
</div>
