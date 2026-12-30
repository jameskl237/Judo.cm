{{-- Dans un bloc x-data="share(…)" qui contient aussi la vidéo : resources/js/share.js --}}
<div {{ $attributes }}>
    <button type="button" class="btn btn-light" x-on:click="toggle()" x-bind:aria-expanded="open" aria-controls="share-panel"><x-icon name="share" />{{ __('Partager') }}</button>
    <div id="share-panel" style="display: none" x-show="open" class="card mt-3 grid gap-4">
        <label class="flex min-h-11 items-center gap-3" x-bind:class="{ 'text-muted': !at }"><input type="checkbox" x-model="fromHere" x-bind:disabled="!at" x-on:change="copied = false" class="size-5 shrink-0 accent-brand">
            <span>{{ __('Commencer à') }} <span x-text="clock" class="font-semibold tabular-nums"></span></span></label>
        <p class="text-sm text-muted">{{ __('Pour choisir un autre moment, déplacez la vidéo ou mettez-la en pause.') }}</p>
        <div class="flex flex-wrap gap-3">
            <input type="text" readonly x-ref="field" x-bind:value="link" x-on:focus="$el.select()" aria-label="{{ __('Lien à partager') }}" class="input min-w-0 flex-1 basis-56">
            <button type="button" class="btn btn-primary max-sm:flex-1" x-on:click="copy()">{{ __('Copier le lien') }}</button>
            <button type="button" style="display: none" x-show="canSend" class="btn btn-light max-sm:flex-1" x-on:click="send()">{{ __('Envoyer') }}</button>
        </div>
        <p role="status" class="text-sm font-semibold text-brand-dark empty:hidden" x-text="copied ? @js(__('Lien copié.')) : failed ? @js(__('Copie impossible : sélectionnez le lien et copiez-le.')) : ''"></p>
    </div>
</div>
