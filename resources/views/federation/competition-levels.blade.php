{{-- Niveau de chaque compétition commencée : ses points au classement national (ATH-06). --}}
<form wire:submit="saveLevels" class="card min-w-0">
    <h2 class="text-xl font-extrabold">{{ __('Niveau de chaque compétition') }}</h2>
    <p class="mt-1 mb-4 text-sm text-muted">{{ __('Le niveau se choisit à la création de la compétition. Corrigez-le ici, même une fois la compétition terminée.') }}</p>
    <fieldset @disabled(! $editable)>
        <ul class="divide-y divide-line">
            @forelse ($competitions as $event)
                <li wire:key="{{ $event->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 py-3">
                    <span class="min-w-0 flex-1 basis-60"><span class="block font-bold">{{ $event->title }}</span><span class="block text-sm text-muted">{{ $event->dates }} · {{ $event->city }}</span></span>
                    <span class="w-full sm:w-64"><select wire:model="levels.{{ $event->id }}" aria-label="{{ __('Niveau de :title', ['title' => $event->title]) }}" class="input">
                        <option value="">{{ __('Aucun point') }}</option>
                        @foreach ($levelOptions as $level) @if ($level->active || $level->id === $event->competition_level_id) <option value="{{ $level->id }}">{{ __($level->name) }}</option> @endif @endforeach
                    </select>
                    @error("levels.{$event->id}") <span class="mt-1 block text-sm font-medium text-flag-red">{{ $message }}</span> @enderror</span>
                </li>
            @empty
                <li class="py-4 text-muted">{{ __('Aucune compétition n’a encore commencé.') }}</li>
            @endforelse
        </ul>
    </fieldset>
    @if ($editable && $competitions->isNotEmpty()) <div class="mt-6 flex justify-end"><button class="btn btn-primary" wire:loading.attr="disabled">{{ __('Enregistrer les niveaux') }}</button></div> @endif
</form>
