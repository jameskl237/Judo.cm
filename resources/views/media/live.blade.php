<div class="space-y-5" wire:poll.10s>
    @assets @vite('resources/js/app.js') @endassets
    <a href="{{ route('calendar.show', $event) }}" class="link">← {{ $event->title }}</a>
    <x-page-header :title="__('Direct vidéo')" :subtitle="$event->title.' · '.$event->dates">
        <a href="{{ route('calendar.results', $event) }}" class="btn btn-light"><x-icon name="medal" />{{ __('Résultats') }}</a>
        @if ($hasOrder) <a href="{{ route('calendar.order', $event) }}" class="btn btn-light"><x-icon name="clock" />{{ __('Ordre de passage') }}</a> @endif
    </x-page-header>
    @if ($streams->isEmpty())
        <p class="card text-muted">{{ __('Aucun tatami n’est filmé en ce moment. L’image s’affichera ici dès qu’un direct commence.') }}</p>
        @if ($hasVideos) <a href="{{ route('videos', ['competition' => $event->id]) }}" class="btn btn-light"><x-icon name="video" />{{ __('Vidéos des combats') }}</a> @endif
    @else
        @if ($streams->count() > 1 || ! $stream)
            <x-tabs action="show" :label="__('Choisir un tatami')" :current="(string) $shown" :options="$streams->map(fn ($row) => [__('Tatami :tatami', ['tatami' => $row->tatami]), null])->all()" />
        @endif
        <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="min-w-0">
                @if ($stream)
                    {{-- La page se met à jour sans relancer l'image. --}}
                    <x-video-player wire:key="video-{{ $stream->id }}-{{ $stream->live_since->getTimestamp() }}" :src="$stream->playback_url" :label="__('Direct du tatami :tatami', ['tatami' => $shown])" :loop="$stream->provider === 'simulated'" live />
                    <p class="mt-2 text-sm text-muted">{{ __('L’image arrive quelques secondes après le score. Le son est coupé au départ.') }}</p>
                @else
                    <p class="card text-muted">{{ __('Le direct du tatami :tatami est interrompu. Il reprendra ici dès que l’image revient.', ['tatami' => $shown]) }}</p>
                @endif
            </div>
            @if ($contest) <x-live-contest wire:key="live-{{ $contest->id }}-{{ $state['sequence'] }}" :$event :$contest :$state />
            @else <p class="card text-muted">{{ __('Aucun combat appelé sur ce tatami.') }}</p> @endif
        </div>
    @endif
</div>
