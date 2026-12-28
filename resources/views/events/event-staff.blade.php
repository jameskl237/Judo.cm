<div class="max-w-5xl space-y-6">
    <x-page-header title="Désignations" :subtitle="$event->title.' · '.$event->dates"><a href="{{ route('events.show', $event) }}" class="btn btn-light">Retour à l’événement</a></x-page-header>
    <x-status />
    <div @class(['grid items-start gap-5', 'lg:grid-cols-[1fr_22rem]' => $canDesignate])>
        <section class="card">
            @foreach ($roles as $option)
                @php($group = $event->designations->where('role', $option))
                <h2 class="eyebrow mt-6 mb-1 first:mt-0">{{ $option->label() }} · {{ $group->count() }}</h2>
                <ul class="divide-y divide-line border-y border-line">
                    @forelse ($group as $designation)
                        <li wire:key="{{ $designation->id }}" class="flex items-center gap-3 py-3"><x-avatar :initials="$designation->user->initials" />
                            <div class="min-w-0 flex-1"><p class="font-bold">{{ $designation->user->full_name }}</p>@if ($designation->position) <p class="text-sm text-muted">{{ $designation->position }}</p> @endif</div>
                            @if ($canDesignate) <button type="button" wire:click="remove('{{ $designation->id }}')" wire:confirm="Retirer {{ $designation->user->full_name }} de cet événement ?" class="btn btn-danger px-3! py-2! text-sm!">Retirer</button> @endif
                        </li>
                    @empty
                        <li class="py-4 text-muted">Personne pour le moment.</li>
                    @endforelse
                </ul>
            @endforeach
            @if (! $canDesignate) <p class="mt-5 rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink">Seul le président désigne le staff et les arbitres.</p> @endif
        </section>
        @if ($canDesignate)
            <form wire:submit="add" class="card space-y-5">
                <h2 class="text-lg font-extrabold">Désigner</h2>
                <x-select name="role" label="Rôle" wire:model.live="role">@foreach ($roles as $option) <option value="{{ $option->value }}">{{ $option->label() }}</option> @endforeach</x-select>
                <x-select name="user_id" label="Personne" wire:key="people-{{ $role }}"><option value="">{{ $candidates->isEmpty() ? 'Aucun compte disponible' : 'Choisir…' }}</option>
                    @foreach ($candidates as $user) <option value="{{ $user->id }}">{{ $user->full_name }}{{ $role === 'referee' && $proposed->has($user->id) ? ' · engagé par '.$proposed[$user->id]->club->name : '' }}</option> @endforeach
                </x-select>
                <x-field name="position" label="Fonction (facultatif)" maxlength="100" :placeholder="$role === 'referee' ? 'Continental' : 'Responsable de la pesée'" />
                <button class="btn btn-primary w-full" wire:loading.attr="disabled">Désigner</button>
                <p class="text-sm text-muted">{{ $event->published_at ? 'La personne reçoit une alerte tout de suite.' : 'La personne sera prévenue à la publication.' }}</p>
            </form>
        @endif
    </div>
</div>
