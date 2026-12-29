@php
    use App\Enums\{DrawFormat, DrawStatus};
    $tone = fn (?DrawStatus $status) => match ($status) { DrawStatus::Published => 'green', DrawStatus::Draft => 'yellow', default => 'gray' };
    $published = $draw?->status === DrawStatus::Published;
@endphp
<div class="space-y-6">
    <x-page-header title="Tirages" :subtitle="$event->title.' · '.$event->dates">
        <a href="{{ route('events.show', $event) }}" class="btn btn-light">Retour à l’événement</a>
        @if ($open && $missing) <button type="button" wire:click="generateMissing" wire:loading.attr="disabled" class="btn btn-primary">Tirer les catégories restantes ({{ $missing }})</button> @endif
    </x-page-header>
    <x-status />
    <x-form-errors name="draw" />
    @if (! $open) <p class="rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink">L’événement est annulé ou terminé : ses tirages ne changent plus.</p> @endif
    <div class="grid items-start gap-5 xl:grid-cols-[20rem_minmax(0,1fr)]">
        <div class="grid min-w-0 gap-5">
            <section class="card">
                <div class="mb-2 flex items-center justify-between gap-3"><h2 class="text-lg font-extrabold">Catégories</h2>
                    @if ($statuses->count() > 1) <button type="button" x-on:click="$wire.printed = $wire.printed.length === {{ $statuses->count() }} ? [] : @js($statuses->keys())" class="link text-sm" x-text="$wire.printed.length === {{ $statuses->count() }} ? 'Tout décocher' : 'Tout cocher'">Tout cocher</button> @endif</div>
                <ul class="divide-y divide-line">
                    @forelse ($categories as $row)
                        <li wire:key="{{ $row->id }}" @class(['flex items-center gap-1 pl-2', 'row-selected' => $row->id === $category])>
                            <input type="checkbox" wire:model="printed" value="{{ $row->id }}" aria-label="Imprimer {{ $row->label }}" class="size-5 shrink-0 accent-brand" @disabled(! $statuses->has($row->id))>
                            <button type="button" wire:click="select('{{ $row->id }}')" class="flex w-full items-center justify-between gap-3 px-2 py-3 text-left hover:opacity-75">
                                <span><span class="block font-bold">{{ $row->label }}</span><span class="block text-sm text-muted">{{ $counts[$row->id] ?? 0 }} {{ ($counts[$row->id] ?? 0) > 1 ? 'pesés' : 'pesé' }}</span></span>
                                <x-badge :tone="$tone($statuses[$row->id] ?? null)">{{ ($statuses[$row->id] ?? null)?->label() ?? 'À tirer' }}</x-badge>
                            </button></li>
                    @empty
                        <li class="py-6 text-center text-muted">Aucun athlète pesé. Un tirage ne prend que les athlètes validés et pesés.</li>
                    @endforelse
                </ul>
                @if ($statuses->isNotEmpty())
                    <form method="GET" action="{{ route('events.draws.print', $event) }}" target="_blank" class="mt-4">
                        <template x-for="id in $wire.printed" :key="id"><input type="hidden" name="categories[]" :value="id"></template>
                        <button x-bind:disabled="! $wire.printed.length" class="btn btn-light w-full"><x-icon name="download" /><span>Imprimer en PDF (<span x-text="$wire.printed.length">{{ count($printed) }}</span>)</span></button>
                    </form>
                    <p class="mt-2 text-sm text-muted">Cochez une ou plusieurs catégories. Un brouillon porte la mention « Brouillon ».</p>
                @endif
            </section>
            @if ($open)
                <details class="card" @if ($errors->hasAny(['pool_max', 'groups_max'])) open @endif wire:ignore.self>
                    <summary class="cursor-pointer text-lg font-extrabold">Critères de la compétition</summary>
                    <form wire:submit="saveSettings" class="mt-4 grid gap-4">
                        @foreach (['pool_max' => ['Poule unique jusqu’à', '2 à 10 athlètes'], 'groups_max' => ['Poules puis tableau jusqu’à', 'Vide : jamais. Au-delà, élimination directe avec repêchage.']] as $name => [$label, $hint])
                            <div><label for="{{ $name }}" class="mb-1.5 block text-sm font-semibold">{{ $label }}</label>
                                <input id="{{ $name }}" wire:model="settings.{{ $name }}" inputmode="numeric" class="input" aria-describedby="{{ $name }}-hint">
                                <p id="{{ $name }}-hint" @class(['mt-1.5 text-sm', 'font-medium text-flag-red' => $errors->has($name), 'text-muted' => ! $errors->has($name)])>{{ $errors->first($name) ?: $hint }}</p></div>
                        @endforeach
                        <div><label for="seeds" class="mb-1.5 block text-sm font-semibold">Têtes de série au plus</label>
                            <select id="seeds" wire:model="settings.seeds" class="input"><option value="0">Aucune</option><option value="4">4</option><option value="8">8</option></select></div>
                        <x-checkbox name="settings.separate_clubs">Éloigner les athlètes d’un même club</x-checkbox>
                        <x-checkbox name="settings.separate_regions">Éloigner aussi ceux d’une même région</x-checkbox>
                        <button class="btn btn-light" wire:loading.attr="disabled">Enregistrer les critères</button>
                    </form>
                </details>
            @endif
        </div>
        <div class="grid min-w-0 gap-5">
            @if ($current)
                <section class="card" wire:key="draw-{{ $current->id }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div><h2 class="text-xl font-extrabold">{{ $current->label }}</h2>
                            <p class="mt-1 text-sm text-muted">{{ $draw ? $draw->format->label().' · '.count($draw->entrants).(count($draw->entrants) > 1 ? ' athlètes' : ' athlète') : 'Pas encore de tirage' }}</p></div>
                        @if ($draw) <x-badge :tone="$tone($draw->status)">{{ $draw->status->label() }}</x-badge> @endif
                    </div>
                    @if ($unweighed || $unpaid)
                        <p class="mt-4 rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink">Hors de ce tirage : {{ collect([$unweighed ? $unweighed.($unweighed > 1 ? ' athlètes validés mais pas pesés' : ' athlète validé mais pas pesé') : null, $unpaid ? $unpaid.($unpaid > 1 ? ' athlètes dont le supplément n’est pas payé' : ' athlète dont le supplément n’est pas payé') : null])->filter()->join(' et ') }}.</p>
                    @endif
                    @if ($outdated) <p class="mt-4 rounded-xl bg-rose px-4 py-3 text-sm font-medium text-rose-ink">La liste des athlètes pesés a changé depuis ce tirage. Relancez-le avant de publier.</p> @endif
                    @if ($draw?->warnings)
                        <ul class="mt-4 space-y-1 rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink"><li class="font-bold">Séparation incomplète</li>@foreach ($draw->warnings as $warning) <li>{{ $warning }}</li> @endforeach</ul>
                    @endif
                    @if ($draw)
                        <x-draw-bracket :$draw class="mt-6" />
                        <dl class="mt-6 grid gap-1 rounded-xl bg-paper px-4 py-3 text-sm break-all">
                            <div><dt class="inline font-semibold">Graine :</dt> <dd class="inline text-muted">{{ $draw->seed }}</dd></div>
                            @if ($published)
                                <div><dt class="inline font-semibold">Empreinte :</dt> <dd class="inline text-muted">{{ $draw->fingerprint }}</dd></div>
                                <div><dt class="inline font-semibold">Publié :</dt> <dd class="inline text-muted">le {{ $draw->published_at->timezone('Africa/Douala')->format('d/m/Y à H:i') }} par {{ $draw->publishedBy->full_name }}</dd></div>
                                <div><dt class="inline font-semibold">Contrôle :</dt> <dd @class(['inline font-semibold', 'text-brand' => $verified, 'text-flag-red' => ! $verified])>{{ $verified ? 'le calcul refait avec cette graine donne le même tableau.' : 'le tableau ne correspond plus à sa graine et à son empreinte.' }}</dd></div>
                            @endif
                        </dl>
                    @endif
                    @if ($open && $draw)
                        <div class="mt-5 flex flex-wrap gap-3">
                            <a href="{{ route('events.draws.print', ['event' => $event, 'categories' => [$current->id]]) }}" target="_blank" class="btn btn-light"><x-icon name="download" />Imprimer cette catégorie</a>
                            @if ($published)
                                <a href="{{ route('calendar.draws', ['event' => $event, 'categorie' => $current->id]) }}" class="btn btn-light">Page publique</a>
                                <button type="button" wire:click="$toggle('withdrawing')" class="btn btn-danger">Retirer ce tirage</button>
                            @else
                                <button type="button" wire:click="publish('{{ $draw->id }}')" wire:confirm="Publier ce tirage ? Il sera figé et visible de tous." wire:loading.attr="disabled" class="btn btn-primary" @disabled($outdated)><x-icon name="check" />Publier ce tirage</button>
                            @endif
                        </div>
                        @if ($published && $withdrawing)
                            <form wire:submit="withdraw('{{ $draw->id }}')" class="mt-4 grid gap-3 rounded-xl bg-paper p-4 sm:grid-cols-[1fr_auto] sm:items-end"><x-field name="reason" label="Motif, envoyé aux clubs et gardé dans le journal" maxlength="500" required /><button class="btn btn-danger">Confirmer le retrait</button></form>
                        @endif
                    @endif
                </section>
                @if ($open && ! $published && $entries->isNotEmpty())
                    <form wire:submit="generate" class="card grid gap-4">
                        <h2 class="text-lg font-extrabold">{{ $draw ? 'Relancer le tirage' : 'Préparer le tirage' }}</h2>
                        <x-select name="format" label="Format"><option value="">Selon le nombre d’athlètes</option>
                            @foreach ([DrawFormat::Pool, DrawFormat::Groups, DrawFormat::Elimination] as $option) <option value="{{ $option->value }}">{{ $option->label() }}</option> @endforeach
                        </x-select>
                        @if ($seedCount)
                            <div><h3 class="text-sm font-semibold">Têtes de série</h3>
                                <p class="mt-1 text-sm text-muted">Numérotez-les dans l’ordre du classement national. Le classement les placera seul quand il existera sur Judo.cm.</p></div>
                            <x-form-errors name="seeds" />
                            @foreach ($errors->get('seeds.*') as $messages) <p class="text-sm font-medium text-flag-red">{{ $messages[0] }}</p> @endforeach
                            <ul class="grid gap-x-6 sm:grid-cols-2">
                                @foreach ($entries as $entry)
                                    <li wire:key="rank-{{ $entry->id }}" class="flex items-center justify-between gap-3 border-b border-line py-2">
                                        <span class="min-w-0"><span class="block font-semibold">{{ $entry->person_name }}</span><span class="block text-sm text-muted">{{ $entry->club->name }}</span></span>
                                        <select wire:model="ranks.{{ $entry->id }}" aria-label="Tête de série de {{ $entry->person_name }}" class="input w-20! shrink-0 px-2!"><option value="">—</option>
                                            @for ($rank = 1; $rank <= min($seedCount, $entries->count()); $rank++) <option value="{{ $rank }}">TS{{ $rank }}</option> @endfor
                                        </select></li>
                                @endforeach
                            </ul>
                        @endif
                        <button class="btn {{ $draw ? 'btn-light' : 'btn-primary' }} justify-self-start" wire:loading.attr="disabled">{{ $draw ? 'Relancer avec une nouvelle graine' : 'Effectuer le tirage' }}</button>
                    </form>
                @endif
                @if ($withdrawn->isNotEmpty())
                    <section class="card"><h2 class="mb-2 text-lg font-extrabold">Tirages retirés</h2>
                        <ul class="divide-y divide-line text-sm">@foreach ($withdrawn as $old) <li class="py-2.5"><strong>{{ $old->withdrawal_reason }}</strong><p class="text-muted">Publié le {{ $old->published_at->timezone('Africa/Douala')->format('d/m/Y H:i') }}, retiré le {{ $old->withdrawn_at->timezone('Africa/Douala')->format('d/m/Y H:i') }} par {{ $old->withdrawnBy->full_name }}</p></li> @endforeach</ul></section>
                @endif
            @endif
        </div>
    </div>
</div>
