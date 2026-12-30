<div class="space-y-5" wire:poll.10s>
    @assets @vite('resources/js/app.js') @endassets
    <a href="{{ route('calendar.show', $event) }}" class="link">← {{ $event->title }}</a>
    <x-page-header :title="__('Direct vidéo')" :subtitle="$event->title.' · '.$event->dates">
        <a href="{{ route('calendar.results', $event) }}" class="btn btn-light"><x-icon name="medal" />{{ __('Résultats') }}</a>
        @if ($hasOrder) <a href="{{ route('calendar.order', $event) }}" class="btn btn-light"><x-icon name="clock" />{{ __('Ordre de passage') }}</a> @endif
    </x-page-header>
    @if ($streams->isEmpty())
        <p class="card text-muted">{{ __('Aucun tatami n’est filmé en ce moment. L’image s’affichera ici dès qu’un direct commence.') }}</p>
    @else
        @if ($streams->count() > 1 || ! $stream)
            <x-tabs action="show" :label="__('Choisir un tatami')" :current="(string) $shown" :options="$streams->map(fn ($row) => [__('Tatami :tatami', ['tatami' => $row->tatami]), null])->all()" />
        @endif
        <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="min-w-0">
                @if ($stream)
                    {{-- La page se met à jour sans relancer l'image. --}}
                    <div wire:key="video-{{ $stream->id }}-{{ $stream->live_since->getTimestamp() }}" wire:ignore x-data="{ failed: false }" class="relative overflow-hidden rounded-2xl bg-black">
                        <video src="{{ url($stream->playback_url) }}" @if ($stream->provider === 'simulated') loop @endif autoplay muted playsinline controls x-on:error="failed = true" x-on:playing="failed = false" class="aspect-video w-full" aria-label="{{ __('Direct du tatami :tatami', ['tatami' => $shown]) }}"></video>
                        <div style="display: none" x-show="failed" role="alert" class="absolute inset-0 grid place-content-center justify-items-center gap-4 bg-black px-6 text-center text-white">
                            <p>{{ __('L’image ne se charge pas. Vérifiez votre connexion, puis réessayez.') }}</p>
                            <button type="button" class="btn btn-light" x-on:click="failed = false; $root.querySelector('video').load()">{{ __('Réessayer') }}</button>
                        </div>
                    </div>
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
