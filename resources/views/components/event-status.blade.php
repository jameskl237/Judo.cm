@props(['event'])
@php([$tone, $label] = match (true) {
    $event->status === App\Enums\EventStatus::Cancelled => ['red', __('Annulé')],
    $event->status === App\Enums\EventStatus::Draft => ['gray', __('Brouillon')],
    $event->isOver() => ['gray', __('Terminé')],
    $event->acceptsEntries() => ['green', __('Engagements ouverts')],
    default => ['blue', __('Publié')],
})
<x-badge :$tone {{ $attributes }}>{{ $label }}</x-badge>
