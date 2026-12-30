<div class="max-w-5xl space-y-6">
    <x-page-header :title="__('Contenus techniques')" :subtitle="__('Vidéos de katas, techniques, documents et méthodologies, par grade.')">
        <a href="{{ route('academy') }}" class="btn btn-light">{{ __('Page publique') }}</a>
        <a href="{{ route('academy.create') }}" class="btn btn-primary"><x-icon name="plus" />{{ __('Nouveau contenu') }}</a>
    </x-page-header>
    <x-status />
    @if ($tabs) <x-tabs :options="$tabs" :current="$tab" action="show" :label="__('Contenus à afficher')" /> @endif
    @if ($contents->isEmpty())
        <p class="card text-center text-muted">{{ $tab === 'a-valider' ? __('Aucun contenu n’attend votre validation.') : __('Vous n’avez pas encore écrit de contenu.') }}</p>
    @else
        <ul class="grid gap-3">
            @foreach ($contents as $content)
                <li wire:key="{{ $content->id }}" class="card relative flex items-start gap-4 hover:border-brand">
                    <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-brand-soft text-brand-dark"><x-icon :name="$content->type?->value ?? 'book'" /></span>
                    <div class="min-w-0 flex-1"><a href="{{ $tab === 'a-valider' ? route('academy.show', $content) : route('academy.edit', $content) }}" class="font-extrabold break-words after:absolute after:inset-0">{{ $content->title }}</a>
                        <p class="mt-1 text-sm text-muted">{{ $content->grade_label }} · {{ $content->theme->label() }}@if ($tab === 'a-valider') · {{ $content->author->full_name }} · {{ $content->submitted_at->timezone('Africa/Douala')->format(__('d/m/Y')) }} @elseif (! $content->file) · {{ __('fichier à envoyer') }} @endif</p>
                        @if ($content->return_reason && $tab !== 'a-valider') <p class="mt-1 text-sm font-medium text-rose-ink">{{ __('À corriger : :reason', ['reason' => $content->return_reason]) }}</p> @endif
                        <p class="mt-2"><x-badge :tone="$content->state->tone()">{{ $content->state->label() }}</x-badge></p></div>
                </li>
            @endforeach
        </ul>
        {{ $contents->links() }}
    @endif
</div>
