<div class="max-w-5xl space-y-6">
    <x-page-header :title="$event ? __('Modifier :title', ['title' => $event->title]) : __('Nouvel événement')" :subtitle="$event?->published_at ? __('Déjà publié : les changements sont visibles tout de suite') : __('Brouillon · visible par la fédération uniquement')" />
    <form wire:submit="submit" class="card space-y-6">
        <x-form-errors name="status" />
        <h2 class="eyebrow">{{ __('Informations') }}</h2>
        <div class="grid gap-5 sm:grid-cols-2">
            <x-select name="type" :label="__('Type')" wire:model.live="type" :disabled="(bool) $event?->published_at">
                @foreach ($types as $option) <option value="{{ $option->value }}">{{ $option->label() }}</option> @endforeach
            </x-select>
            @if ($type === 'competition')
                <x-select name="competition_level_id" :label="__('Niveau (classement national)')">
                    <option value="">{{ __('Aucun point') }}</option>
                    @foreach ($levels as $option) <option value="{{ $option->id }}">{{ __($option->name) }} · {{ __(':points points au premier', ['points' => $option->points_1]) }}</option> @endforeach
                </x-select>
            @endif
            <x-field name="title" :label="__('Nom de l’événement')" maxlength="150" required />
            <x-select name="region_id" :label="__('Région')" required>
                <option value="">{{ __('Choisir…') }}</option>
                @foreach ($regions as $option) <option value="{{ $option->id }}">{{ $option->name }}</option> @endforeach
            </x-select>
            <x-field name="city" :label="__('Ville')" maxlength="80" required />
            <x-field name="venue" :label="__('Salle (facultatif)')" maxlength="120" />
            <x-select name="min_grade_id" :label="__('Grade minimum')">
                <option value="">{{ __('Aucun') }}</option>
                @foreach ($grades as $option) <option value="{{ $option->id }}">{{ __($option->name) }}</option> @endforeach
            </x-select>
            <x-field name="starts_on" :label="__('Début')" type="date" required />
            <x-field name="ends_on" :label="__('Fin')" type="date" required />
            <x-field name="entry_deadline" :label="__('Date limite d’engagement')" type="date" :hint="$type === 'competition' ? __('Ce jour est encore ouvert ; ensuite tout est bloqué pour les clubs.') : __('Laissez vide si l’événement ne reçoit aucun engagement.')" />
            <x-field name="entry_fee" :label="__('Frais d’engagement (FCFA)')" inputmode="numeric" :hint="__(':choice Laissez vide si c’est gratuit.', ['choice' => $type === 'competition' ? __('Par athlète.') : __('Par personne engagée.')])" />
        </div>
        <div>
            <label for="description" class="mb-1.5 block text-sm font-semibold">{{ __('Description (facultatif)') }}</label>
            <textarea id="description" wire:model="description" rows="4" maxlength="2000" class="input"></textarea>
            @error('description') <p class="mt-1.5 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror
        </div>
        @if ($type === 'competition')
            <fieldset wire:key="categories" class="space-y-5">
                <legend class="eyebrow">{{ __('Catégories ouvertes') }}</legend>
                <x-form-errors name="categories" />
                @forelse ($weights as $age => $bySex)
                    <div><h3 class="mb-2 font-bold">{{ $age }}</h3>
                        @foreach ($bySex as $sex => $options)
                            <div class="mb-3 flex flex-wrap items-center gap-2"><span class="w-20 text-sm text-muted">{{ $sex }}</span>
                                @foreach ($options as $option)
                                    <label class="cursor-pointer rounded-full border border-line px-3.5 py-2 text-sm font-semibold has-checked:border-brand/30 has-checked:bg-brand-soft has-checked:text-brand-dark has-focus-visible:outline-2 has-focus-visible:outline-brand">
                                        <input type="checkbox" wire:model="categories" value="{{ $option->id }}" class="mr-1.5 accent-brand">{{ $option->label }}</label>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                @empty
                    <p class="text-muted">{{ __('Aucune catégorie de poids n\'est active. Un administrateur peut les ajouter dans les paramètres.') }}</p>
                @endforelse
            </fieldset>
        @endif
        <div class="flex justify-between gap-3">
            <a href="{{ $event ? route('events.show', $event) : route('events') }}" class="btn btn-light">{{ __('Annuler') }}</a>
            <button class="btn btn-primary" wire:loading.attr="disabled">{{ $event ? __('Enregistrer') : __('Enregistrer en brouillon') }}</button>
        </div>
    </form>
</div>
