@props(['event'])
@php([$tone, $label] = match (true) {
    $event->status === App\Enums\EventStatus::Cancelled => ['red', 'Annulé'],
    $event->status === App\Enums\EventStatus::Draft => ['gray', 'Brouillon'],
    $event->isOver() => ['gray', 'Terminé'],
    $event->acceptsEntries() => ['green', 'Engagements ouverts'],
    default => ['blue', 'Publié'],
})
<x-badge :$tone {{ $attributes }}>{{ $label }}</x-badge>
