<div class="mx-auto max-w-3xl space-y-5">
    @assets @vite('resources/js/app.js') @endassets
    <a href="{{ $content->isPublished() ? route('academy') : route('academy.manage') }}" class="link">← {{ $content->isPublished() ? __('Académie') : __('Contenus techniques') }}</a>
    <div><h1 class="text-3xl font-extrabold break-words">{{ $content->title }}</h1>
        <p class="mt-3 flex flex-wrap gap-2"><x-badge :dot="false" tone="green">{{ $content->grade_label }}</x-badge><x-badge :dot="false">{{ $content->theme->label() }}</x-badge>
            @unless ($content->isPublished()) <x-badge :tone="$content->state->tone()">{{ $content->state->label() }}</x-badge> @endunless</p>
        <p class="mt-3 text-sm text-muted">{{ __('Par :name', ['name' => $content->author->full_name]) }}@if ($content->published_at) · {{ $content->published_at->timezone('Africa/Douala')->format(__('d/m/Y')) }} @endif</p></div>
    <x-status />
    <x-form-errors name="content" />
    @if ($content->type === App\Enums\ContentType::Video)
        <div wire:key="video" x-data="share({ url: @js(route('academy.show', $content)), title: @js($content->title) })" x-on:pause.capture="read()" x-on:seeked.capture="read()">
            <x-video-player :src="$content->file_url" :label="$content->title" />
            @if ($content->isPublished()) <x-share-video class="mt-4" /> @endif
        </div>
    @elseif ($content->file)
        <p class="card flex flex-wrap items-center gap-4"><span class="grid size-12 shrink-0 place-items-center rounded-xl bg-brand-soft text-brand-dark"><x-icon name="document" /></span><span class="mr-auto font-semibold">{{ __('Document PDF') }}</span>
            <a href="{{ $content->file_url }}" target="_blank" class="btn btn-primary">{{ __('Ouvrir le document') }}</a></p>
    @endif
    <p class="card break-words whitespace-pre-line">{{ $content->description }}</p>
    @if ($isAuthor)
        <p><a href="{{ route('academy.edit', $content) }}" class="btn btn-light">{{ __('Modifier') }}</a></p>
    @elseif ($canReview)
        <section class="card grid gap-3" aria-labelledby="review-title">
            <h2 id="review-title" class="text-lg font-extrabold">{{ $content->isPublished() ? __('Retirer ce contenu') : __('Votre décision') }}</h2>
            @if ($returning)
                <form wire:submit="sendBack" class="grid gap-3"><x-field name="reason" :label="__('Que faut-il corriger ?')" :hint="__('Lu par l’auteur. Le public ne voit pas ce contenu en attendant.')" maxlength="500" required />
                    <div class="flex flex-wrap gap-3"><button class="btn btn-danger" wire:loading.attr="disabled">{{ __('Renvoyer à l’auteur') }}</button><button type="button" wire:click="askReturn" class="btn btn-light">{{ __('Annuler') }}</button></div></form>
            @else
                <div class="flex flex-wrap gap-3">
                    @unless ($content->isPublished()) <button type="button" wire:click="publish" wire:loading.attr="disabled" class="btn btn-primary">{{ __('Valider et publier') }}</button> @endunless
                    <button type="button" wire:click="askReturn" class="btn btn-danger">{{ __('Renvoyer à l’auteur') }}</button></div>
            @endif
        </section>
    @endif
</div>
