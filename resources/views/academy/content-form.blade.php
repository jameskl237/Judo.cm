<div class="max-w-2xl space-y-6">
    @assets @vite('resources/js/app.js') @endassets
    <x-page-header :title="$content ? __('Modifier le contenu') : __('Nouveau contenu')" />
    @if ($content) <p><x-badge :tone="$content->state->tone()">{{ $content->state->label() }}</x-badge></p> @endif
    <x-status />
    <x-form-errors name="content" />
    @if ($content?->return_reason) <p class="rounded-xl bg-rose p-4 text-sm font-medium text-rose-ink">{{ __('À corriger : :reason', ['reason' => $content->return_reason]) }}</p> @endif
    @if ($content?->isPublished()) <p class="rounded-xl bg-warm p-4 text-sm font-medium text-warm-ink">{{ __('Ce contenu est en ligne. Le modifier le retire du public jusqu’à une nouvelle validation.') }}</p>
    @elseif ($content?->state === App\Enums\ContentState::Submitted) <p class="rounded-xl bg-warm p-4 text-sm font-medium text-warm-ink">{{ __('Ce contenu attend le staff technique. Le modifier annule l’envoi : il faudra le renvoyer.') }}</p> @endif
    <form wire:submit="save" class="card grid gap-5">
        <x-field name="title" :label="__('Titre')" maxlength="150" required />
        <div class="grid gap-5 sm:grid-cols-2">
            <x-select name="grade_id" :label="__('Grade')"><option value="">{{ __('Tous les grades') }}</option>
                @foreach ($grades as $grade) <option value="{{ $grade->id }}">{{ __($grade->name) }}</option> @endforeach</x-select>
            <x-select name="theme" :label="__('Thème')" required><option value="">{{ __('Choisir…') }}</option>
                @foreach ($themes as $row) <option value="{{ $row->value }}">{{ $row->label() }}</option> @endforeach</x-select>
        </div>
        <div><label for="description" class="mb-1.5 block text-sm font-semibold">{{ __('Description') }}</label>
            <textarea id="description" wire:model="description" rows="6" maxlength="5000" required class="input" @error('description') aria-invalid="true" aria-describedby="description-error" @enderror></textarea>
            @error('description') <p id="description-error" class="mt-1.5 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror</div>
        <div class="flex flex-wrap justify-between gap-3"><a href="{{ route('academy.manage', ['vue' => 'mes-contenus']) }}" class="btn btn-light">{{ __('Retour') }}</a>
            <button class="btn {{ $content ? 'btn-light' : 'btn-primary' }}" wire:loading.attr="disabled">{{ $content ? __('Enregistrer') : __('Enregistrer et ajouter le fichier') }}</button></div>
    </form>
    @if ($content)
        <section class="card grid gap-5" aria-labelledby="file-title">
            <h2 id="file-title" class="text-lg font-extrabold">{{ __('Vidéo ou document') }}</h2>
            @if ($content->file) <p class="flex flex-wrap items-center gap-3 text-sm"><x-icon :name="$content->type->value" /><span class="mr-auto font-semibold">{{ $content->type->label() }}</span><a href="{{ route('academy.show', $content) }}" class="link">{{ __('Voir le contenu') }}</a></p> @endif
            <form wire:ignore class="grid gap-4" x-on:submit.prevent="send()" x-data="videoUpload(@js(['start' => route('academy.uploads.store', $content), 'append' => route('academy.uploads.append', 'UPLOAD'), 'token' => csrf_token(), 'failure' => __('L’envoi a échoué. Recommencez : il reprendra où il s’est arrêté.')]))">
                <div><label for="file" class="mb-1.5 block text-sm font-semibold">{{ $content->file ? __('Remplacer le fichier') : __('Choisir le fichier') }}</label>
                    <input id="file" type="file" accept="video/mp4,video/quicktime,video/webm,application/pdf,.mp4,.m4v,.mov,.webm,.pdf" x-on:change="choose($el.files[0])" x-bind:disabled="busy" required class="input h-auto! py-2.5!">
                    <p class="mt-1.5 text-sm text-muted">{{ __('Vidéo MP4, MOV ou WebM, ou PDF, :size Mo au plus. Enregistrez d’abord vos changements de texte.', ['size' => intdiv(App\Services\Academy\ContentFileService::MAX_BYTES, 1024 * 1024)]) }}</p></div>
                <x-upload-progress />
                <div class="flex flex-wrap gap-3"><button class="btn {{ $content->file ? 'btn-light' : 'btn-primary' }}" x-bind:disabled="busy">{{ __('Envoyer le fichier') }}</button>
                    <button type="button" style="display: none" x-show="busy" x-on:click="stop()" class="btn btn-light">{{ __('Arrêter l’envoi') }}</button></div>
            </form>
        </section>
        <div class="flex flex-wrap justify-between gap-3">
            <button type="button" wire:click="delete" wire:confirm="{{ __('Supprimer ce contenu et son fichier ? C’est définitif.') }}" class="btn btn-danger">{{ __('Supprimer') }}</button>
            @if ($content->file && in_array($content->state, [App\Enums\ContentState::Draft, App\Enums\ContentState::Returned], true))
                <button type="button" wire:click="submit" wire:loading.attr="disabled" class="btn btn-primary">{{ __('Envoyer pour validation') }}</button> @endif
        </div>
    @endif
</div>
