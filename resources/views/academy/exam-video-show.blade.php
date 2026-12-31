@php($public = $video->candidate === null || $video->candidate->diploma !== null)
<div class="mx-auto max-w-3xl space-y-5">
    @assets @vite('resources/js/app.js') @endassets
    <a href="{{ route('calendar.show', $video->event) }}" class="link">← {{ $video->event->title }}</a>
    <x-page-header :title="$video->label" :subtitle="$video->event->dates.' · '.$video->event->place" />
    @unless ($public) <p class="rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink">{{ __('Cette vidéo n’est pas publique : seuls le candidat, son club, le staff technique et la fédération la voient.') }}</p> @endunless
    <div x-data="share({ url: @js(route('dan.video', $video)), title: @js($video->label) })" x-on:pause.capture="read()" x-on:seeked.capture="read()">
        <x-video-player :src="route('dan.video.file', $video, false)" :label="$video->label" />
        @if ($public) <x-share-video class="mt-4" /> @endif
    </div>
    @if ($canDelete) <button type="button" wire:click="delete" wire:confirm="{{ __('Supprimer cette vidéo ? Le fichier sera effacé.') }}" class="btn btn-danger">{{ __('Supprimer la vidéo') }}</button>
    @else <p class="text-sm text-muted">{{ __('Vous êtes sur cette vidéo, ou votre enfant ? Vous pouvez') }} <a href="mailto:{{ config('federation.removal_email') }}?subject={{ rawurlencode(__('Retrait de la vidéo :id', ['id' => $video->id])) }}" class="link">{{ __('demander son retrait à la fédération') }}</a>.</p> @endif
</div>
