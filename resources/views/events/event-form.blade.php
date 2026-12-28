<div class="max-w-5xl space-y-6">
    <x-page-header :title="$event ? 'Modifier '.$event->title : 'Nouvel événement'" :subtitle="$event?->published_at ? 'Déjà publié : les changements sont visibles tout de suite' : 'Brouillon · visible par la fédération uniquement'" />
    <form wire:submit="submit" class="card space-y-6">
        <x-form-errors name="status" />
        <h2 class="eyebrow">Informations</h2>
        <div class="grid gap-5 sm:grid-cols-2">
            <x-select name="type" label="Type" wire:model.live="type" :disabled="(bool) $event?->published_at">
                @foreach ($types as $option) <option value="{{ $option->value }}">{{ $option->label() }}</option> @endforeach
            </x-select>
            <x-field name="title" label="Nom de l’événement" maxlength="150" required />
            <x-select name="region_id" label="Région" required>
                <option value="">Choisir…</option>
                @foreach ($regions as $option) <option value="{{ $option->id }}">{{ $option->name }}</option> @endforeach
            </x-select>
            <x-field name="city" label="Ville" maxlength="80" required />
            <x-field name="venue" label="Salle (facultatif)" maxlength="120" />
            <x-select name="min_grade_id" label="Grade minimum">
                <option value="">Aucun</option>
                @foreach ($grades as $option) <option value="{{ $option->id }}">{{ $option->name }}</option> @endforeach
            </x-select>
            <x-field name="starts_on" label="Début" type="date" required />
            <x-field name="ends_on" label="Fin" type="date" required />
            <x-field name="entry_deadline" label="Date limite d’engagement" type="date" :hint="$type === 'competition' ? 'Ce jour est encore ouvert ; ensuite tout est bloqué pour les clubs.' : 'Laissez vide si l’événement ne reçoit aucun engagement.'" />
            <x-field name="entry_fee" label="Frais d’engagement (FCFA)" inputmode="numeric" :hint="($type === 'competition' ? 'Par athlète.' : 'Par personne engagée.').' Laissez vide si c’est gratuit.'" />
        </div>
        <div>
            <label for="description" class="mb-1.5 block text-sm font-semibold">Description (facultatif)</label>
            <textarea id="description" wire:model="description" rows="4" maxlength="2000" class="input"></textarea>
            @error('description') <p class="mt-1.5 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror
        </div>
        @if ($type === 'competition')
            <fieldset wire:key="categories" class="space-y-5">
                <legend class="eyebrow">Catégories ouvertes</legend>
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
                    <p class="text-muted">Aucune catégorie de poids n'est active. Un administrateur peut les ajouter dans les paramètres.</p>
                @endforelse
            </fieldset>
        @endif
        <div class="flex justify-between gap-3">
            <a href="{{ $event ? route('events.show', $event) : route('events') }}" class="btn btn-light">Annuler</a>
            <button class="btn btn-primary" wire:loading.attr="disabled">{{ $event ? 'Enregistrer' : 'Enregistrer en brouillon' }}</button>
        </div>
    </form>
</div>
