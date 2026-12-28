@props(['rows'])
<dl {{ $attributes->class('divide-y divide-line border-y border-line text-sm') }}>
    @foreach ($rows as $label => $value)
        <div class="flex justify-between gap-4 py-2.5"><dt class="text-muted">{{ $label }}</dt><dd class="min-w-0 text-right font-semibold break-words">{{ $value ?? '—' }}</dd></div>
    @endforeach
</dl>
