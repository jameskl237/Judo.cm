<div class="space-y-6">
    <x-page-header :title="__('Annonces')" :subtitle="__('Informez les clubs, les arbitres ou une région')" />
    <x-status />
    <div class="grid items-start gap-5 xl:grid-cols-[1.5fr_1fr]">
        <form wire:submit="send" class="card space-y-5">
            <h2 class="text-lg font-extrabold">{{ __('Nouvelle annonce') }}</h2>
            <fieldset>
                <legend class="eyebrow mb-2">{{ __('Destinataires') }}</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach ($options as $option)
                        <label class="cursor-pointer rounded-full border border-line px-4 py-2 text-sm font-semibold text-muted has-checked:border-brand/40 has-checked:bg-brand-soft has-checked:text-brand-dark has-focus-visible:outline-2 has-focus-visible:outline-brand">
                            <input type="checkbox" class="sr-only" value="{{ $option->value }}" wire:model.live="audiences">{{ $option->label() }}</label>
                    @endforeach
                </div>
                @error('audiences') <p class="mt-2 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror
            </fieldset>
            <x-select name="region_id" :label="__('Région (limite les clubs et les coachs)')" wire:change="$refresh">
                <option value="">{{ __('Toutes les régions') }}</option>
                @foreach ($regions as $region) <option value="{{ $region->id }}">{{ $region->name }}</option> @endforeach
            </x-select>
            <p class="text-sm text-muted" role="status"><strong class="text-ink">{{ $recipients }} {{ $recipients > 1 ? __('comptes') : __('compte') }}</strong> {{ __(':choice ce message dans l\'application.', ['choice' => $recipients > 1 ? __('recevront') : __('recevra')]) }}</p>
            <x-field name="title" :label="__('Titre')" maxlength="120" required />
            <div>
                <label for="body" class="mb-1.5 block text-sm font-semibold">{{ __('Message') }}</label>
                <textarea id="body" rows="6" maxlength="{{ $maxBody }}" wire:model="body" required class="input" @error('body') aria-invalid="true" aria-describedby="body-error" @enderror></textarea>
                @error('body') <p id="body-error" class="mt-1.5 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror
                <p class="mt-1 text-right text-xs text-muted"><span x-text="$wire.body.length">0</span> / {{ $maxBody }}</p>
            </div>
            <x-checkbox name="by_email">{{ __('Envoyer aussi par e-mail') }}</x-checkbox>
            <button class="btn btn-primary w-full sm:w-auto" wire:loading.attr="disabled" wire:confirm="{{ __('Envoyer cette annonce maintenant ?') }}"><x-icon name="megaphone" />{{ __('Envoyer maintenant') }}</button>
        </form>
        <section class="card">
            <h2 class="mb-2 text-lg font-extrabold">{{ __('Envoyées récemment') }}</h2>
            <ul class="divide-y divide-line">
                @forelse ($sent as $announcement)
                    <li wire:key="{{ $announcement->id }}" class="py-3">
                        <p class="flex justify-between gap-3"><strong class="min-w-0 break-words">{{ $announcement->title }}</strong><span class="text-sm text-muted">{{ $announcement->created_at->format(__('d/m')) }}</span></p>
                        <p class="mt-1 text-sm text-muted">{{ $announcement->audiences->map->label()->implode(', ') }}{{ $announcement->region ? ' · '.$announcement->region->name : '' }}{{ $announcement->by_email ? ' '.__('· e-mail') : '' }}</p>
                        <p class="mt-1 text-sm">{{ __('Lu par') }} <strong>{{ __(':read_count sur :recipients_count', ['read_count' => $announcement->read_count, 'recipients_count' => $announcement->recipients_count]) }}</strong></p>
                    </li>
                @empty
                    <li class="py-6 text-muted">{{ __('Aucune annonce envoyée.') }}</li>
                @endforelse
            </ul>
            <div class="mt-4">{{ $sent->links() }}</div>
        </section>
    </div>
</div>
