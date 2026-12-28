@props(['club', 'size' => 'size-11'])
@if ($club->logo_url)
    <img src="{{ $club->logo_url }}" alt="" {{ $attributes->class([$size, 'shrink-0 rounded-full border border-line bg-white object-cover']) }}>
@else
    <span aria-hidden="true" {{ $attributes->class([$size, 'grid shrink-0 place-items-center rounded-full bg-warm font-bold text-warm-ink']) }}>{{ $club->initials }}</span>
@endif
