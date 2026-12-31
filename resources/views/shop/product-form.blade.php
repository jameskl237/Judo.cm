@php($labels = ['size' => __('Taille'), 'color' => __('Couleur'), 'price' => __('Prix en FCFA'), 'stock' => __('Stock')])
<div class="max-w-4xl space-y-6">
    <x-page-header :title="$product ? __('Modifier :name', ['name' => $product->name]) : __('Nouveau produit')" />
    <x-status />
    <form wire:submit="save" class="space-y-6">
        <section class="card space-y-5">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-field name="name" :label="__('Nom du produit')" maxlength="120" required />
                <x-select name="kind" :label="__('Type de produit')" required><option value="">{{ __('Choisir…') }}</option>
                    @foreach (App\Enums\ProductKind::cases() as $row) <option value="{{ $row->value }}">{{ $row->label() }}</option> @endforeach</x-select>
            </div>
            <div><label for="description" class="mb-1.5 block text-sm font-semibold">{{ __('Description (facultatif)') }}</label>
                <textarea id="description" wire:model="description" rows="4" maxlength="2000" class="input"></textarea>
                @error('description') <p class="mt-1.5 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror</div>
            <x-checkbox name="visible">{{ __('Montrer ce produit dans la boutique') }}</x-checkbox>
        </section>

        <section class="card space-y-4" aria-labelledby="photos-title">
            <h2 id="photos-title" class="text-lg font-extrabold">{{ __('Photos') }}</h2>
            @if ($kept || $added)
                <ul class="flex flex-wrap gap-3">
                    @foreach (['kept' => $urls, 'added' => array_map(fn ($photo) => $photo->temporaryUrl(), $added)] as $list => $links)
                        @foreach (array_values($links) as $index => $url)
                            <li wire:key="{{ $list }}-{{ $list === 'kept' ? $kept[$index] : $added[$index]->getFilename() }}" class="relative size-24 overflow-hidden rounded-xl border border-line bg-white"><img src="{{ $url }}" alt="" class="size-full object-contain">
                                <button type="button" wire:click="removePhoto('{{ $list }}', {{ $index }})" aria-label="{{ __('Retirer la photo') }}" title="{{ __('Retirer la photo') }}" class="absolute top-1 right-1 grid size-8 place-items-center rounded-lg bg-ink/80 text-paper hover:bg-flag-red"><x-icon name="close" /></button></li>
                        @endforeach
                    @endforeach
                </ul>
                <p class="text-sm text-muted">{{ __('La première photo est celle de la liste des produits.') }}</p>
            @endif
            @if (count($kept) + count($added) < App\Services\Shop\ProductService::MAX_PHOTOS)
                {{-- Un champ neuf après chaque ajout : la photo choisie est déjà dans la liste. --}}
                <div wire:key="photo-{{ count($kept) + count($added) }}"><x-file name="photo" :label="__('Ajouter une photo')" accept="image/jpeg,image/png,image/webp" :hint="__('JPG, PNG ou WebP, 2 Mo au plus.')" /></div>
            @endif
            <x-form-errors name="photos" />
            @foreach ($errors->get('photos.*') as $messages) <p class="text-sm font-medium text-flag-red">{{ $messages[0] }}</p> @endforeach
        </section>

        <section class="card space-y-4" aria-labelledby="rows-title">
            <div><h2 id="rows-title" class="text-lg font-extrabold">{{ __('Tailles, couleurs et prix') }}</h2>
                <p class="mt-1 text-sm text-muted">{{ __('Une ligne par taille et couleur. Pour un produit sans choix, laissez une seule ligne avec seulement le prix.') }}</p>
                <p class="mt-1 text-sm text-muted">{{ __('Le stock baisse à chaque commande payée. Laissez-le vide pour vendre sans compter.') }}</p></div>
            <details class="rounded-xl bg-paper p-4" @if (! $product) open @endif>
                <summary class="cursor-pointer font-semibold">{{ __('Remplir plusieurs lignes d’un coup') }}</summary>
                <div class="mt-4 grid items-end gap-4 sm:grid-cols-2">
                    <x-field name="sizes" :label="__('Tailles, séparées par des virgules')" placeholder="150, 160, 170" wire:keydown.enter.prevent="fillRows" />
                    <x-field name="colors" :label="__('Couleurs, séparées par des virgules')" :placeholder="__('Blanc, Bleu')" wire:keydown.enter.prevent="fillRows" />
                    <x-field name="price" :label="__('Prix en FCFA')" type="number" min="1" inputmode="numeric" wire:keydown.enter.prevent="fillRows" />
                    <x-field name="stock" :label="__('Stock de chaque ligne (facultatif)')" type="number" min="0" inputmode="numeric" wire:keydown.enter.prevent="fillRows" />
                </div>
                <button type="button" wire:click="fillRows" class="btn btn-light mt-4">{{ __('Ajouter ces lignes') }}</button>
            </details>
            <x-form-errors name="rows" />
            <div class="table-box"><table class="table-form">
                <thead class="eyebrow border-b border-line"><tr>@foreach ($labels as $label) <th>{{ $label }}</th> @endforeach<th>{{ __('En vente') }}</th><th><span class="sr-only">{{ __('Retirer') }}</span></th></tr></thead>
                <tbody class="divide-y divide-line">
                    @foreach ($rows as $index => $row)
                        <tr wire:key="{{ $row['id'] ?? 'ligne-'.$index }}">
                            @foreach ($labels as $column => $label)
                                @php($model = "rows.$index.$column")
                                <td data-label="{{ $label }}"><input type="{{ in_array($column, ['price', 'stock']) ? 'number' : 'text' }}" @if ($column === 'price') min="1" inputmode="numeric" @elseif ($column === 'stock') min="0" inputmode="numeric" @else maxlength="40" @endif wire:model="{{ $model }}" aria-label="{{ __(':value, ligne :value_2', ['value' => $label, 'value_2' => $index + 1]) }}" class="input min-w-24">
                                    @foreach ([...$errors->get($model), ...($column === 'stock' ? $errors->get($model.'_seen') : [])] as $message) <p class="mt-1 text-sm font-medium text-flag-red">{{ $message }}</p> @endforeach</td>
                            @endforeach
                            <td data-label="{{ __('En vente') }}"><input type="checkbox" wire:model="rows.{{ $index }}.available" aria-label="{{ __(':value, ligne :value_2', ['value' => __('En vente'), 'value_2' => $index + 1]) }}" class="mt-3 ml-1 size-5 accent-brand"></td>
                            <td>@if (count($rows) > 1) <button type="button" wire:click="removeRow({{ $index }})" class="link mt-3 text-sm">{{ __('Retirer') }}</button> @endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            <button type="button" wire:click="addRow" class="btn btn-light"><x-icon name="plus" />{{ __('Ajouter une ligne') }}</button>
        </section>
        <div class="flex justify-between gap-3"><a href="{{ $product ? route('shop.show', $product) : route('shop') }}" class="btn btn-light">{{ __('Annuler') }}</a>
            <span class="flex flex-wrap justify-end gap-3">@unless ($product) <button type="button" wire:click="save(true)" wire:loading.attr="disabled" class="btn btn-light">{{ __('Enregistrer et ajouter une vidéo') }}</button> @endunless
                <button class="btn btn-primary" wire:loading.attr="disabled">{{ __('Enregistrer') }}</button></span></div>
    </form>
    @if ($product)
        @assets @vite('resources/js/app.js') @endassets
        <section id="videos" class="card space-y-4" aria-labelledby="videos-title">
            <div><h2 id="videos-title" class="text-lg font-extrabold">{{ __('Vidéos') }}</h2>
                <p class="mt-1 text-sm text-muted">{{ __('Enregistrez d’abord vos autres changements : la page se recharge après l’envoi.') }}</p></div>
            @foreach ($product->videos as $video)
                <div wire:key="{{ $video->id }}" class="flex flex-wrap items-end gap-4"><x-video-player :src="route('shop.video', $video, false)" :label="__('Vidéo :number', ['number' => $loop->iteration])" class="w-full sm:max-w-sm" />
                    <button type="button" wire:click="deleteVideo('{{ $video->id }}')" wire:confirm="{{ __('Supprimer cette vidéo ? Le fichier sera effacé.') }}" class="btn btn-danger">{{ __('Supprimer') }}</button></div>
            @endforeach
            @if ($product->videos->count() < App\Services\Shop\ProductVideoService::MAX_VIDEOS)
                <form wire:ignore class="grid gap-4" x-on:submit.prevent="send()" x-data="videoUpload(@js(['start' => route('shop.videos.store', $product), 'append' => route('shop.videos.append', 'UPLOAD'), 'token' => csrf_token(), 'failure' => __('L’envoi a échoué. Recommencez : il reprendra où il s’est arrêté.')]))">
                    <div><label for="video" class="mb-1.5 block text-sm font-semibold">{{ __('Fichier vidéo') }}</label>
                        <input id="video" type="file" accept="video/mp4,video/quicktime,video/webm,.mp4,.m4v,.mov,.webm" x-on:change="choose($el.files[0])" x-bind:disabled="busy" required class="input h-auto! py-2.5!">
                        <p class="mt-1.5 text-sm text-muted">{{ __('MP4, MOV ou WebM, :size Mo au plus.', ['size' => intdiv(App\Services\Media\VideoUploadService::MAX_BYTES, 1024 * 1024)]) }}</p></div>
                    <x-upload-progress />
                    <div class="flex flex-wrap gap-3"><button class="btn btn-primary" x-bind:disabled="busy">{{ __('Envoyer la vidéo') }}</button>
                        <button type="button" style="display: none" x-show="busy" x-on:click="stop()" class="btn btn-light">{{ __('Arrêter l’envoi') }}</button></div>
                </form>
            @endif
        </section>
    @endif
</div>
