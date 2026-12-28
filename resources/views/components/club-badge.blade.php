@props(['club', 'size' => 'size-10 text-sm'])
@if ($club->logo_url)
    <img src="{{ $club->logo_url }}" alt="" {{ $attributes->class([$size, 'shrink-0 rounded-full border border-line bg-white object-cover']) }}>
@else
    <x-avatar :initials="$club->initials" :$size {{ $attributes }} />
@endif
