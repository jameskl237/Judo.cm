@props(['src', 'label', 'live' => false, 'loop' => false])
<div wire:ignore x-data="{ failed: false }" {{ $attributes->class('relative overflow-hidden rounded-2xl bg-black') }}>
    <video src="{{ url($src) }}" @if ($live) autoplay muted @else preload="metadata" @endif @if ($loop) loop @endif playsinline controls x-on:error="failed = true" x-on:playing="failed = false" class="aspect-video w-full" aria-label="{{ $label }}"></video>
    <div style="display: none" x-show="failed" role="alert" class="absolute inset-0 grid place-content-center justify-items-center gap-4 bg-black px-6 text-center text-white">
        <p>{{ __('L’image ne se charge pas. Vérifiez votre connexion, puis réessayez.') }}</p>
        <button type="button" class="btn btn-light" x-on:click="failed = false; $root.querySelector('video').load()">{{ __('Réessayer') }}</button>
    </div>
</div>
