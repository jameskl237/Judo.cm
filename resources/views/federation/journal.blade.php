<div class="space-y-6">
    <x-page-header :title="__('Journal des actions')" :subtitle="__('Connexions, validations, paiements et réglages')">
        <button type="button" wire:click="export" wire:loading.attr="disabled" class="btn btn-light"><x-icon name="download" />{{ __('Exporter') }}</button>
    </x-page-header>
    <section class="card">
        <div class="mb-4 flex flex-wrap items-center gap-3">
            <x-search placeholder="{{ __('Action ou acteur…') }}" label="{{ __('Rechercher dans le journal') }}" />
            <select wire:model.live="type" aria-label="{{ __('Filtrer par type') }}" class="input w-auto">
                <option value="">{{ __('Tous les types') }}</option>
                @foreach ($types as $value => $label) <option value="{{ $value }}">{{ $label }}</option> @endforeach
            </select>
            <select wire:model.live="days" aria-label="{{ __('Filtrer par période') }}" class="input w-auto">
                <option value="1">{{ __('24 dernières heures') }}</option><option value="7">{{ __('7 derniers jours') }}</option><option value="30">{{ __('30 derniers jours') }}</option><option value="">{{ __('Tout le journal') }}</option>
            </select>
            <x-badge>{{ __('Lecture seule') }}</x-badge>
        </div>
        <div class="overflow-x-auto">
            <table class="table-list">
                <thead class="eyebrow border-b border-line"><tr><th>{{ __('Date') }}</th><th>{{ __('Acteur') }}</th><th>{{ __('Action') }}</th><th class="hidden sm:table-cell">{{ __('Type') }}</th><th class="hidden md:table-cell">{{ __('Adresse IP') }}</th></tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($logs as $log)
                        @php($type = App\Services\Identity\AuditJournal::type($log))
                        <tr wire:key="{{ $log->id }}">
                            <td class="text-sm whitespace-nowrap text-muted">{{ $log->created_at->tz('Africa/Douala')->format(__('d/m H:i')) }}</td>
                            <td><span class="flex items-center gap-2 font-semibold"><x-avatar :initials="$log->actor->initials ?? 'S'" size="size-8 text-xs" class="hidden sm:grid" />{{ $log->actor->full_name ?? __('Système') }}</span></td>
                            <td><span class="block font-semibold">{{ App\Services\Identity\AuditJournal::label($log) }}</span><span class="block text-sm text-muted">{{ $subjects[$log->id] ?? '' }}</span></td>
                            <td class="hidden sm:table-cell"><x-badge :dot="false" :tone="match ($type) { 'Licence', 'Club', 'Athlète' => 'green', 'Paiement' => 'blue', 'Tarifs', 'Paramètres', 'Saison' => 'yellow', default => 'gray' }">{{ $type }}</x-badge></td>
                            <td class="hidden text-sm text-muted md:table-cell">{{ $log->ip_address ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted">{{ __('Aucune action ne correspond.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $logs->links() }}</div>
    </section>
</div>
