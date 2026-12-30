<div class="max-w-2xl space-y-6">
    @assets @vite('resources/js/app.js') @endassets
    <x-page-header :title="__('Ajouter une vidéo')" :subtitle="$event->title.' · '.$event->dates">
        <a href="{{ route('events.streams', $event) }}" class="btn btn-light"><x-icon name="video" />{{ __('Direct vidéo') }}</a>
    </x-page-header>
    <p class="text-muted">{{ __('Pour un combat filmé au téléphone ou à la caméra, sans direct. La vidéo est publique dès la fin de l’envoi.') }}</p>
    @if ($contests->isEmpty())
        <p class="card text-muted">{{ __('Aucun combat n’attend de vidéo : ils en ont déjà une, ou leur résultat n’est pas validé.') }}</p>
    @else
        <form wire:ignore class="card grid gap-5" x-on:submit.prevent="send()" x-data="videoUpload(@js(['start' => route('videos.uploads.store', 'CONTEST'), 'append' => route('videos.uploads.append', 'UPLOAD'), 'token' => csrf_token(), 'failure' => __('L’envoi a échoué. Recommencez : il reprendra où il s’est arrêté.')]))">
            <div><label for="contest" class="mb-1.5 block text-sm font-semibold">{{ __('Combat') }}</label>
                <select id="contest" x-model="contest" x-bind:disabled="busy" required class="input"><option value="">{{ __('Choisir un combat') }}</option>
                    @foreach ($contests as $category => $rows)
                        <optgroup label="{{ $category }}">@foreach ($rows as $contest) <option value="{{ $contest->id }}">{{ __('Combat :number · :white contre :blue', ['number' => $contest->number, 'white' => $contest->white->person_name, 'blue' => $contest->blue->person_name]) }}</option> @endforeach</optgroup>
                    @endforeach</select></div>
            <div><label for="file" class="mb-1.5 block text-sm font-semibold">{{ __('Fichier vidéo') }}</label>
                <input id="file" type="file" accept="video/mp4,video/quicktime,video/webm,.mp4,.m4v,.mov,.webm" x-on:change="choose($el.files[0])" x-bind:disabled="busy" required class="input h-auto! py-2.5!">
                <p class="mt-1.5 text-sm text-muted">{{ __('MP4, MOV ou WebM, :size Mo au plus. Vérifiez que l’on voit bien ce combat.', ['size' => intdiv(App\Services\Media\VideoUploadService::MAX_BYTES, 1024 * 1024)]) }}</p></div>
            <div style="display: none" x-show="busy" role="status"><div class="h-3 overflow-hidden rounded-full bg-soft"><div class="h-full bg-brand transition-[width]" x-bind:style="`width: ${percent}%`"></div></div>
                <p class="mt-1.5 text-sm font-semibold" x-text="waiting ? @js(__('Connexion coupée. L’envoi reprendra tout seul…')) : percent === 100 ? @js(__('Mise en ligne…')) : @js(__('Envoi en cours, gardez cette page ouverte :')) + ' ' + percent + ' %'"></p></div>
            <p style="display: none" x-show="error" x-text="error" role="alert" class="rounded-xl bg-rose p-4 text-sm font-medium text-rose-ink"></p>
            <div class="flex flex-wrap gap-3">
                <button class="btn btn-primary" x-bind:disabled="busy">{{ __('Envoyer la vidéo') }}</button>
                <button type="button" style="display: none" x-show="busy" x-on:click="stop()" class="btn btn-light">{{ __('Arrêter l’envoi') }}</button>
            </div>
        </form>
    @endif
</div>
