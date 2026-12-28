@props(['label', 'value', 'icon', 'tone' => 'green', 'href' => null])
@php($tag = $href ? 'a' : 'div')
<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->class(['card flex flex-col p-4! sm:p-5!', 'transition hover:border-brand/40' => $href]) }}>
    <div class="flex items-start justify-between gap-2">
        <p class="text-sm text-muted">{{ $label }}</p>
        <span @class(['grid size-9 shrink-0 place-items-center rounded-xl', match ($tone) {
            'yellow' => 'bg-warm text-warm-ink', 'red' => 'bg-rose text-rose-ink', 'blue' => 'bg-sky text-sky-ink', default => 'bg-brand-soft text-brand',
        }])><x-icon :name="$icon" /></span>
    </div>
    <p class="mt-2 text-2xl font-extrabold tracking-tight sm:text-3xl">{{ $value }}</p>
    @if ($slot->isNotEmpty()) <div class="mt-2 text-xs font-semibold text-muted">{{ $slot }}</div> @endif
</{{ $tag }}>
