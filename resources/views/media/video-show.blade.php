<div class="space-y-5">
    @assets @vite('resources/js/app.js') @endassets
    <a href="{{ route('videos', ['competition' => $event->id]) }}" class="link">← {{ __('Vidéos de la compétition') }}</a>
    <x-page-header :title="$contest->draw->category->label.' · '.$contest->stage()" :subtitle="$event->title.' · '.$video->starts_at->timezone('Africa/Douala')->format(__('d/m/Y à H:i'))" />
    <x-status />
    <x-form-errors name="video" />
    @if ($video->withdrawn_at)
        <div class="rounded-xl bg-rose p-4 text-sm text-rose-ink"><p class="font-semibold">{{ __('Vidéo retirée le :date par :name. Seule la fédération voit cette page.', ['date' => $video->withdrawn_at->timezone('Africa/Douala')->format(__('d/m/Y à H:i')), 'name' => $video->withdrawnBy->full_name]) }}</p>
            <p class="mt-1">{{ __('Motif : :reason', ['reason' => $video->withdrawal_reason]) }}</p>
            @unless ($video->clip_removed_at) <p class="mt-1">{{ __('Le service vidéo n’a pas encore effacé l’extrait : nouvel essai chaque minute.') }}</p> @endunless</div>
    @endif
    <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_22rem]">
        @if ($video->withdrawn_at) <p class="card text-muted">{{ __('Cette vidéo n’est plus diffusée.') }}</p>
        @else
            <div x-data="share({ url: @js(route('videos.show', $video)), title: @js(__(':white contre :blue', ['white' => $contest->white->person_name, 'blue' => $contest->blue->person_name])) })" x-on:pause.capture="read()" x-on:seeked.capture="read()">
                <x-video-player :src="$video->playback_url" :label="__('Vidéo du combat, :white contre :blue', ['white' => $contest->white->person_name, 'blue' => $contest->blue->person_name])" />
                <x-share-video class="mt-4" />
            </div>
        @endif
        <section class="card" aria-labelledby="fight-title">
            <h2 id="fight-title" class="text-lg font-extrabold">{{ __('Le combat') }}</h2>
            <div class="mt-2"><x-contest-sides :$contest links /></div>
            <p class="mt-4 flex flex-wrap gap-x-5 gap-y-1 text-sm">
                <a href="{{ route('calendar.results', $event) }}#c-{{ $contest->draw->event_category_id }}" class="link">{{ __('Résultats de la catégorie') }}</a></p>
            @can('withdraw-videos')
                <div class="mt-5 grid gap-3 border-t border-line pt-5">
                    @if ($video->withdrawn_at && $video->isLost())
                        <p class="text-sm text-muted">{{ __('Cette vidéo ajoutée à la main est effacée : elle ne peut pas être remise en ligne.') }}</p>
                        <button type="button" wire:click="restore" wire:confirm="{{ __('Permettre au staff d’ajouter une nouvelle vidéo de ce combat ?') }}" wire:loading.attr="disabled" class="btn btn-light">{{ __('Permettre un nouvel ajout') }}</button>
                    @elseif ($video->withdrawn_at)
                        <button type="button" wire:click="restore" wire:confirm="{{ __('Remettre cette vidéo en ligne ? Tout le monde pourra la voir.') }}" wire:loading.attr="disabled" class="btn btn-light">{{ __('Remettre en ligne') }}</button>
                    @elseif ($withdrawing)
                        <form wire:submit="withdraw" class="grid gap-3"><x-field name="reason" :label="__('Motif du retrait')" :hint="__('Vu par la fédération seulement. Exemple : demande du parent d’un mineur.')" maxlength="500" required />
                            <button class="btn btn-danger" wire:loading.attr="disabled">{{ __('Confirmer le retrait') }}</button><button type="button" wire:click="askWithdraw" class="btn btn-light">{{ __('Annuler') }}</button></form>
                    @else
                        <button type="button" wire:click="askWithdraw" class="btn btn-danger">{{ __('Retirer cette vidéo') }}</button>
                    @endif
                </div>
            @else
                <p class="mt-5 border-t border-line pt-4 text-sm text-muted">{{ __('Vous êtes sur cette vidéo, ou votre enfant ? Vous pouvez') }} <a href="mailto:{{ config('federation.removal_email') }}?subject={{ rawurlencode(__('Retrait de la vidéo :id', ['id' => $video->id])) }}" class="link">{{ __('demander son retrait à la fédération') }}</a>.</p>
            @endcan
        </section>
    </div>
</div>
