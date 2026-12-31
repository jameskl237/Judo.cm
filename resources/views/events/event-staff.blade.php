<div class="max-w-5xl space-y-6">
    <x-page-header :title="__('Désignations')" :subtitle="$event->title.' · '.$event->dates"><a href="{{ route('events.show', $event) }}" class="btn btn-light">{{ __('Retour à l’événement') }}</a></x-page-header>
    <x-status />
    <div @class(['grid items-start gap-5', 'lg:grid-cols-[1fr_22rem]' => $open])>
        <section class="card">
            @foreach ($roles as $option)
                @php($group = $event->designations->where('role', $option))
                <h2 class="eyebrow mt-6 mb-1 first:mt-0">{{ $option === App\Enums\Role::Expert ? __('Jury') : $option->label() }} · {{ $group->count() }}</h2>
                <ul class="divide-y divide-line border-y border-line">
                    @forelse ($group as $designation)
                        <li wire:key="{{ $designation->id }}" class="flex items-center gap-3 py-3"><x-avatar :initials="$designation->user->initials" />
                            <div class="min-w-0 flex-1"><p class="font-bold">{{ $designation->user->full_name }}</p>@if ($designation->position) <p class="text-sm text-muted">{{ $designation->position }}</p> @endif</div>
                            @if (in_array($option, $open, true)) <button type="button" wire:click="remove('{{ $designation->id }}')" wire:confirm="{{ __('Retirer :name de cet événement ?', ['name' => $designation->user->full_name]) }}" class="btn btn-danger px-3! py-2! text-sm!">{{ __('Retirer') }}</button> @endif
                        </li>
                    @empty
                        <li class="py-4 text-muted">{{ __('Personne pour le moment.') }}</li>
                    @endforelse
                </ul>
            @endforeach
            @if (! $open) <p class="mt-5 rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink">{{ __('Seul le président désigne le staff et les arbitres.') }}</p> @endif
        </section>
        @if ($open)
            <form wire:submit="add" class="card space-y-5">
                <h2 class="text-lg font-extrabold">{{ __('Désigner') }}</h2>
                <x-select name="role" :label="__('Rôle')" wire:model.live="role">@foreach ($open as $option) <option value="{{ $option->value }}">{{ $option->label() }}</option> @endforeach</x-select>
                <x-select name="user_id" :label="__('Personne')" wire:key="people-{{ $role }}"><option value="">{{ $candidates->isEmpty() ? __('Aucun compte disponible') : __('Choisir…') }}</option>
                    @foreach ($candidates as $user) <option value="{{ $user->id }}">{{ $user->full_name }}{{ $role === 'referee' && $proposed->has($user->id) ? ' '.__('· engagé par :club', ['club' => $proposed[$user->id]->club->name]) : '' }}</option> @endforeach
                </x-select>
                <x-field name="position" :label="__('Fonction (facultatif)')" maxlength="100" :placeholder="match ($role) { 'referee' => __('Continental'), 'expert' => __('Président du jury'), default => __('Responsable de la pesée') }" />
                <button class="btn btn-primary w-full" wire:loading.attr="disabled">{{ __('Désigner') }}</button>
                <p class="text-sm text-muted">{{ $event->published_at ? __('La personne reçoit une alerte tout de suite.') : __('La personne sera prévenue à la publication.') }}</p>
            </form>
        @endif
    </div>
</div>
