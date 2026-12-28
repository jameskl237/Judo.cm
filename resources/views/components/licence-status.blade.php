@props(['status'])
<x-badge :tone="match ($status) {
    App\Enums\LicenceStatus::Validated => 'green',
    App\Enums\LicenceStatus::Paid => 'yellow',
    App\Enums\LicenceStatus::Requested => 'gray',
    default => 'red',
}" {{ $attributes }}>{{ $status->label() }}</x-badge>
