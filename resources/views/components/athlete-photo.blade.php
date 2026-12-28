@props(['athlete', 'public' => false, 'size' => 'size-10 text-sm'])
@php($url = $public ? $athlete->public_photo_url : $athlete->photo_url)
@if ($url)
    <img src="{{ $url }}" alt="" {{ $attributes->class([$size, 'shrink-0 rounded-full border border-line bg-white object-cover']) }}>
@else
    <x-avatar :initials="$athlete->initials" :$size {{ $attributes }} />
@endif
