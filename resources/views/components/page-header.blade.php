@props(['title', 'subtitle' => null])
<div class="flex flex-wrap items-end justify-between gap-4">
    <div class="min-w-0">
        <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">{{ $title }}</h1>
        @if ($subtitle) <p class="mt-1 text-muted">{{ $subtitle }}</p> @endif
    </div>
    @if ($slot->isNotEmpty()) <div class="flex w-full flex-wrap gap-3 *:flex-auto sm:w-auto sm:*:flex-none">{{ $slot }}</div> @endif
</div>
