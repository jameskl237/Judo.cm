@props(['status'])
<x-badge :tone="match ($status) {
    App\Enums\EntryStatus::Validated => 'green',
    App\Enums\EntryStatus::Pending => 'yellow',
    App\Enums\EntryStatus::Withdrawn => 'gray',
    App\Enums\EntryStatus::Disqualified => 'red',
}" {{ $attributes }}>{{ $status->label() }}</x-badge>
