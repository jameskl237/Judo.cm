@props(['status'])
<x-badge :tone="match ($status) {
    App\Enums\PaymentStatus::Confirmed => 'green',
    App\Enums\PaymentStatus::Pending => 'yellow',
    App\Enums\PaymentStatus::Failed => 'red',
}" {{ $attributes }}>{{ $status->label() }}</x-badge>
