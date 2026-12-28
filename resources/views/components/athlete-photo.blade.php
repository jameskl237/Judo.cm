@props(['athlete', 'public' => false, 'size' => 'size-11'])
@php($url = $public ? $athlete->public_photo_url : $athlete->photo_url)
@if ($url)
    <img src="{{ $url }}" alt="" {{ $attributes->class([$size, 'shrink-0 rounded-full border border-line bg-white object-cover']) }}>
@else
    <span aria-hidden="true" {{ $attributes->class([$size, 'grid shrink-0 place-items-center rounded-full bg-brand-soft font-bold text-brand-dark']) }}>{{ $athlete->initials }}</span>
@endif
