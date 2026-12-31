@php($labels = ['size' => __('Taille'), 'color' => __('Couleur'), 'price' => __('Prix en FCFA')])
<div class="max-w-4xl space-y-6">
    <x-page-header :title="$product ? __('Modifier :name', ['name' => $product->name]) : __('Nouveau produit')" />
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
                <p class="mt-1 text-sm text-muted">{{ __('Une ligne par taille et couleur. Pour un produit sans choix, laissez une seule ligne avec seulement le prix.') }}</p></div>
            <details class="rounded-xl bg-paper p-4" @if (! $product) open @endif>
                <summary class="cursor-pointer font-semibold">{{ __('Remplir plusieurs lignes d’un coup') }}</summary>
                <div class="mt-4 grid items-end gap-4 sm:grid-cols-3">
                    <x-field name="sizes" :label="__('Tailles, séparées par des virgules')" placeholder="150, 160, 170" wire:keydown.enter.prevent="fillRows" />
                    <x-field name="colors" :label="__('Couleurs, séparées par des virgules')" :placeholder="__('Blanc, Bleu')" wire:keydown.enter.prevent="fillRows" />
                    <x-field name="price" :label="__('Prix en FCFA')" type="number" min="1" inputmode="numeric" wire:keydown.enter.prevent="fillRows" />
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
                                <td data-label="{{ $label }}"><input type="{{ $column === 'price' ? 'number' : 'text' }}" @if ($column === 'price') min="1" inputmode="numeric" @else maxlength="40" @endif wire:model="{{ $model }}" aria-label="{{ __(':value, ligne :value_2', ['value' => $label, 'value_2' => $index + 1]) }}" class="input min-w-24">
                                    @error($model) <p class="mt-1 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror</td>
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
            <button class="btn btn-primary" wire:loading.attr="disabled">{{ __('Enregistrer') }}</button></div>
    </form>
</div>
