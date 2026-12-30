<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-3xl font-extrabold">{{ __('Académie') }}</h1><p class="mt-1 text-muted">{{ __('Vidéos et documents des experts de la fédération, par grade.') }}</p></div>
        @can('write-contents') <a href="{{ route('academy.manage') }}" class="btn btn-light">{{ __('Gérer les contenus') }}</a> @endcan
    </div>
    <x-filters :active="[$grade, $theme, $type]">
        <x-slot:search><input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('Technique, kata, mot du titre…') }}" aria-label="{{ __('Rechercher un contenu') }}" class="input"></x-slot:search>
        <select wire:model.live="grade" aria-label="{{ __('Grade') }}" class="input"><option value="">{{ __('Tous les grades') }}</option>
            @foreach ($grades as $row) <option value="{{ $row->id }}">{{ __($row->name) }}</option> @endforeach</select>
        <select wire:model.live="theme" aria-label="{{ __('Thème') }}" class="input"><option value="">{{ __('Tous les thèmes') }}</option>
            @foreach ($themes as $row) <option value="{{ $row->value }}">{{ $row->label() }}</option> @endforeach</select>
        <select wire:model.live="type" aria-label="{{ __('Type') }}" class="input"><option value="">{{ __('Vidéos et documents') }}</option>
            @foreach ($types as $row) <option value="{{ $row->value }}">{{ $row->label() }}</option> @endforeach</select>
    </x-filters>
    @if ($contents->isEmpty())
        <p class="card text-center text-muted">{{ $filtered ? __('Aucun contenu ne correspond.') : __('Aucun contenu pour le moment.') }}</p>
    @else
        <ul class="grid gap-4 md:grid-cols-2">
            @foreach ($contents as $content)
                <li wire:key="{{ $content->id }}" class="card relative flex gap-4 hover:border-brand">
                    <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-brand-soft text-brand-dark"><x-icon :name="$content->type->value" /></span>
                    <div class="min-w-0"><a href="{{ route('academy.show', $content) }}" class="font-extrabold break-words after:absolute after:inset-0">{{ $content->title }}</a>
                        <p class="mt-1 line-clamp-2 text-sm text-muted">{{ $content->description }}</p>
                        <p class="mt-3 flex flex-wrap gap-2"><x-badge :dot="false" tone="green">{{ $content->grade_label }}</x-badge><x-badge :dot="false">{{ $content->theme->label() }}</x-badge><x-badge :dot="false">{{ $content->type->label() }}</x-badge></p></div>
                </li>
            @endforeach
        </ul>
        {{ $contents->links() }}
    @endif
</div>
