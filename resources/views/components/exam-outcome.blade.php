@props(['outcome'])
<x-badge :tone="match ($outcome) { App\Enums\ExamOutcome::Admitted => 'green', App\Enums\ExamOutcome::Rejected => 'red', App\Enums\ExamOutcome::Absent => 'gray', null => 'yellow' }" {{ $attributes }}>{{ $outcome?->label() ?? __('Résultats incomplets') }}</x-badge>
