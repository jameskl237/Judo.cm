@props(['status'])
<x-badge :tone="match ($status) {
    App\Enums\TransferStatus::AwaitingClub => 'blue',
    App\Enums\TransferStatus::Pending => 'yellow',
    App\Enums\TransferStatus::Approved => 'green',
    App\Enums\TransferStatus::Refused => 'red',
}" {{ $attributes }}>{{ $status->label() }}</x-badge>
