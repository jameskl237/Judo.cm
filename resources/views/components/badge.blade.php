@props(['tone' => 'gray', 'dot' => true])
<span {{ $attributes->class([
    'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold whitespace-nowrap',
    match ($tone) {
        'green' => 'bg-brand-soft text-brand-dark',
        'yellow' => 'bg-warm text-warm-ink',
        'red' => 'bg-rose text-rose-ink',
        'blue' => 'bg-sky text-sky-ink',
        default => 'bg-soft text-muted',
    },
]) }}>@if ($dot)<i class="size-1.5 rounded-full bg-current" aria-hidden="true"></i>@endif{{ $slot }}</span>
