<div class="max-w-3xl space-y-6">
    @assets @vite('resources/js/app.js') @endassets
    <x-page-header :title="__('Vidéos du passage')" :subtitle="$event->title.' · '.$event->dates"><a href="{{ route('dan.show', $event) }}" class="btn btn-light">{{ __('Retour au passage') }}</a></x-page-header>
    <x-status />
    <p class="text-sm text-muted">{{ __('Tout le monde voit la vue d’ensemble et les vidéos des admis, une fois leur liste publiée. Les autres vidéos restent entre le candidat, son club, le staff technique et la fédération.') }}</p>
    @if (! $event->hasStarted()) <p class="card text-muted">{{ __('Les vidéos s\'ajoutent à partir du jour du passage.') }}</p>
    @else
        <form wire:ignore class="card grid gap-5" x-on:submit.prevent="send()" x-data="videoUpload(@js(['start' => route('dan.videos.store', [$event, 'CONTEST']), 'append' => route('dan.videos.append', 'UPLOAD'), 'token' => csrf_token(), 'failure' => __('L’envoi a échoué. Recommencez : il reprendra où il s’est arrêté.')]))">
            <div><label for="target" class="mb-1.5 block text-sm font-semibold">{{ __('Ce que montre la vidéo') }}</label>
                <select id="target" x-model="contest" x-bind:disabled="busy" required class="input"><option value="">{{ __('Choisir…') }}</option>
                    <option value="{{ App\Services\Academy\ExamVideoService::WHOLE }}">{{ __('Vue d\'ensemble du passage') }}</option>
                    @foreach ($candidates as $candidate)
                        <optgroup label="{{ $candidate->entry->person_name }} · {{ __($candidate->examGrade->grade->name) }}"><option value="{{ $candidate->id }}">{{ $candidate->entry->person_name }} · {{ __('toutes les épreuves') }}</option>
                            @foreach ($candidate->examGrade->trials() as $trial) <option value="{{ $candidate->id }}-{{ $trial->id }}">{{ $candidate->entry->person_name }} · {{ $trial->name }}</option> @endforeach</optgroup>
                    @endforeach</select></div>
            <div><label for="file" class="mb-1.5 block text-sm font-semibold">{{ __('Fichier vidéo') }}</label>
                <input id="file" type="file" accept="video/mp4,video/quicktime,video/webm,.mp4,.m4v,.mov,.webm" x-on:change="choose($el.files[0])" x-bind:disabled="busy" required class="input h-auto! py-2.5!">
                <p class="mt-1.5 text-sm text-muted">{{ __('MP4, MOV ou WebM, :size Mo au plus.', ['size' => intdiv(App\Services\Media\VideoUploadService::MAX_BYTES, 1024 * 1024)]) }}</p></div>
            <x-upload-progress />
            <div class="flex flex-wrap gap-3"><button class="btn btn-primary" x-bind:disabled="busy">{{ __('Envoyer la vidéo') }}</button>
                <button type="button" style="display: none" x-show="busy" x-on:click="stop()" class="btn btn-light">{{ __('Arrêter l’envoi') }}</button></div>
        </form>
    @endif
    <section class="card" aria-labelledby="videos-title">
        <h2 id="videos-title" class="text-lg font-extrabold">{{ __('Vidéos · :count', ['count' => $videos->count()]) }}</h2>
        <ul class="mt-2 divide-y divide-line">
            @forelse ($videos as $video)
                <li wire:key="{{ $video->id }}" class="flex flex-wrap items-center gap-3 py-3"><a href="{{ route('dan.video', $video) }}" class="mr-auto min-w-40 font-semibold hover:underline">{{ $video->label }}</a>
                    @if ($video->candidate && ! $video->candidate->diploma) <x-badge>{{ __('Dossier seulement') }}</x-badge> @else <x-badge tone="green">{{ __('Publique') }}</x-badge> @endif
                    <button type="button" wire:click="delete('{{ $video->id }}')" wire:confirm="{{ __('Supprimer cette vidéo ? Le fichier sera effacé.') }}" class="btn btn-danger px-3! py-2! text-sm!">{{ __('Supprimer') }}</button></li>
            @empty <li class="py-4 text-muted">{{ __('Aucune vidéo pour le moment.') }}</li>
            @endforelse
        </ul>
    </section>
</div>
