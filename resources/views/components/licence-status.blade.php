@props(['status'])
<span {{ $attributes->class([
    'rounded-full px-3 py-1 text-xs font-semibold whitespace-nowrap',
    match ($status) {
        App\Enums\LicenceStatus::Validated => 'bg-brand-soft text-brand-dark',
        App\Enums\LicenceStatus::Paid => 'bg-warm text-warm-ink',
        App\Enums\LicenceStatus::Requested => 'bg-line text-muted',
        default => 'bg-red-50 text-flag-red',
    },
]) }}>{{ $status->label() }}</span>
