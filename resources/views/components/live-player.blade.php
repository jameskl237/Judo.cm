@props(['stream', 'label'])
{{-- Image d'un direct et ses commandes. Contenu : ce qui se pose sur l'image. --}}
<div x-data="player" {{ $attributes->class('flex flex-col overflow-hidden rounded-2xl bg-black text-white') }} x-bind:class="full && 'rounded-none! fixed inset-0 z-50'">
    <div class="@container relative min-h-0 flex-1" x-bind:class="full ? 'grid place-items-center' : 'aspect-video'">
        {{-- La page se met à jour sans relancer l'image. --}}
        <div wire:key="video-{{ $stream->id }}-{{ $stream->live_since->getTimestamp() }}" wire:ignore class="absolute inset-0">
            <video src="{{ url($stream->playback_url) }}" @if ($stream->provider === 'simulated') loop @endif autoplay muted playsinline disablepictureinpicture class="size-full object-contain" aria-label="{{ $label }}"
                x-init="sync()" x-on:error="failed = true" x-on:playing="failed = false; sync()" x-on:pause="sync()" x-on:volumechange="sync()" x-on:click="toggle()"></video>
        </div>
        <div x-show="score && ! failed">{{ $slot }}</div>
        <div style="display: none" x-show="failed" role="alert" class="absolute inset-0 grid place-content-center justify-items-center gap-4 bg-black px-6 text-center">
            <p>{{ __('L’image ne se charge pas. Vérifiez votre connexion, puis réessayez.') }}</p>
            <button type="button" class="btn btn-light text-ink" x-on:click="retry()">{{ __('Réessayer') }}</button>
        </div>
    </div>
    <div wire:ignore class="flex shrink-0 items-center gap-1 bg-black px-2 pb-[env(safe-area-inset-bottom)] text-xs font-semibold whitespace-nowrap sm:text-sm [&_button]:min-h-11 [&_button]:rounded-lg [&_button]:px-2 sm:[&_button]:px-2.5 [&_button:hover]:bg-white/15 [&_button:focus-visible]:outline-2 [&_button:focus-visible]:outline-flag-yellow">
        <button type="button" x-on:click="toggle()" x-text="paused ? @js(__('Lecture')) : @js(__('Pause'))">{{ __('Pause') }}</button>
        <button type="button" x-on:click="sound()" x-text="muted ? @js(__('Activer le son')) : @js(__('Couper le son'))">{{ __('Activer le son') }}</button>
        <button type="button" x-on:click="showScore()" x-text="score ? @js(__('Masquer le score')) : @js(__('Afficher le score'))" class="ml-auto">{{ __('Masquer le score') }}</button>
        <button type="button" x-on:click="enlarge()" x-bind:aria-label="full ? @js(__('Quitter le plein écran')) : @js(__('Plein écran'))"><x-icon name="expand" /></button>
    </div>
</div>
