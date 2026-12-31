@props(['contest', 'seeds', 'named' => false])
{{-- named : ajoute le nom du combat, quand la colonne ne le dit pas. --}}
@php
    use App\Enums\ContestState;
    $finished = $contest->state === ContestState::Finished;
    $live = ! $finished && $contest->called_at;
    $result = match ($contest->win_reason) { App\Enums\WinReason::Score => 'score', App\Enums\WinReason::TwoWazaAri => '2 waza-ari', default => $contest->win_reason?->label() };
    $won = fn ($id) => $finished && $id && $contest->winner_entry_id === $id;
@endphp
<div {{ $attributes->class(['w-full overflow-hidden rounded-lg border bg-surface', 'border-flag-red ring-1 ring-flag-red' => $live, 'border-line shadow-xs' => ! $live && $contest->white, 'border-dashed border-muted/50' => ! $live && ! $contest->white]) }}>
    <x-draw-side :entry="$contest->white" :from="$contest->white_from" :$seeds :result="$won($contest->white_entry_id) ? $result : null" :lost="$finished && ! $won($contest->white_entry_id)" />
    @unless ($contest->isBye()) <x-draw-side :entry="$contest->blue" :from="$contest->blue_from" :$seeds blue :result="$won($contest->blue_entry_id) ? $result : null" :lost="$finished && ! $won($contest->blue_entry_id)" /> @endunless
    <p @class(['px-3 py-1.5 text-xs font-semibold', 'bg-flag-red text-white' => $live, 'bg-paper text-muted' => ! $live])>{{ $live ? __('En cours ·').' ' : '' }}{{ $named ? $contest->label().' · ' : '' }}{{ $contest->isBye() ? ($contest->phase === App\Enums\ContestPhase::Bronze ? __('médaille sans combat') : ($contest->round === 2 ? __('Vainqueur sans combat') : __('Exempt'))) : __('Combat :number', ['number' => $contest->number]) }}{{ $contest->tatami && ($live || $finished) ? ' '.__('· tatami :tatami', ['tatami' => $contest->tatami]) : '' }}{{ $finished ? ($contest->winner_entry_id ? ' '.__('· terminé') : ' '.__('· aucun vainqueur')) : '' }}</p>
</div>
