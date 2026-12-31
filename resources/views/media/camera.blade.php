<div class="max-w-4xl space-y-5">
    @assets @vite('resources/js/app.js') @endassets
    <x-page-header :title="__('Filmer le tatami :tatami', ['tatami' => $tatami])" :subtitle="$event->title.' · '.$event->dates">
        <a href="{{ route('events.streams', $event) }}" class="btn btn-light">{{ __('Direct vidéo') }}</a>
    </x-page-header>
    <x-form-errors name="stream" />
    @if (! $editable)
        <p class="rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink">{{ __('L’événement est annulé ou terminé : le public ne voit plus de direct.') }}</p>
    @else
        <div wire:ignore x-data="camera({ texts: @js([
            'insecure' => __('Le navigateur ne donne la caméra qu’à une page sécurisée. Ouvrez cette page avec une adresse qui commence par https://.'),
            'unsupported' => __('Ce navigateur ne sait pas envoyer la vidéo. Essayez avec Chrome ou Safari à jour.'),
            'denied' => __('La caméra est refusée. Autorisez-la dans les réglages du navigateur, puis réessayez.'),
            'busy' => __('La caméra est déjà prise par une autre application. Fermez-la, puis réessayez.'),
            'missing' => __('Aucune caméra trouvée. Branchez-en une, puis réessayez.'),
            'unplugged' => __('La caméra ne répond plus. Rebranchez-la ou choisissez-en une autre.'),
            'failed' => __('Le direct n’a pas démarré. Vérifiez la connexion, puis réessayez.'),
            'camera' => __('Caméra'),
        ]) })" class="space-y-4">
            @if ($filmed) <p x-show="! sending" class="rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink">{{ __('Une caméra filme déjà ce tatami.') }}</p> @endif
            <p style="display: none" x-show="error" x-text="error" role="alert" class="rounded-xl bg-rose px-4 py-3 text-sm text-rose-ink"></p>
            <div class="relative overflow-hidden rounded-2xl bg-black text-white">
                <video x-ref="preview" autoplay muted playsinline x-on:resize="measure()" x-on:loadedmetadata="measure()" class="aspect-video max-h-[65dvh] w-full object-contain" aria-label="{{ __('Image de votre caméra') }}"></video>
                <div x-show="state === 'off'" class="absolute inset-0 grid place-content-center justify-items-center gap-4 px-6 text-center">
                    <p>{{ __('Le navigateur demandera l’accès à la caméra et au micro.') }}</p>
                    <button type="button" x-on:click="turnOn()" class="btn btn-light text-ink"><x-icon name="video" />{{ __('Allumer la caméra') }}</button>
                </div>
                <p role="status" class="absolute top-3 left-3 flex gap-2 text-sm font-bold">
                    <span style="display: none" x-show="state === 'live'" class="rounded-full bg-flag-red px-3 py-1">{{ __('En direct') }}</span>
                    <span style="display: none" x-show="state === 'connecting'" class="rounded-full bg-black/70 px-3 py-1">{{ __('Connexion…') }}</span>
                    <span style="display: none" x-show="state === 'lost'" class="rounded-full bg-warm px-3 py-1 text-warm-ink">{{ __('Connexion perdue, nouvel essai…') }}</span>
                </p>
            </div>
            <p style="display: none" x-show="portrait && ! sending" class="rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink">{{ __('Tournez l’appareil à l’horizontale avant de lancer : tout le tatami sera visible.') }}</p>
            <div style="display: none" x-show="state !== 'off'" class="flex flex-wrap items-center gap-3">
                <button type="button" x-show="! sending" x-on:click="start()" class="btn btn-primary"><x-icon name="video" />{{ __('Lancer le direct') }}</button>
                <button type="button" x-show="sending" x-on:click="stop()" class="btn btn-danger">{{ __('Arrêter de filmer') }}</button>
                <button type="button" x-on:click="toggleSound()" x-bind:aria-pressed="! sound" class="btn btn-light" x-text="sound ? @js(__('Couper le micro')) : @js(__('Activer le micro'))"></button>
                <select x-show="devices.length > 1" x-bind:value="device" x-on:change="turnOn($event.target.value)" aria-label="{{ __('Choisir la caméra') }}" class="input w-auto! max-w-full">
                    <template x-for="row in devices" x-bind:key="row.id"><option x-bind:value="row.id" x-text="row.label" x-bind:selected="row.id === device"></option></template>
                </select>
            </div>
            <p class="text-sm text-muted">{{ __('Gardez cette page ouverte et l’appareil branché : fermer la page ou éteindre l’écran coupe le direct.') }}</p>
        </div>
    @endif
</div>
