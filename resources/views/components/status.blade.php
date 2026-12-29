@if (session('status'))
    <p role="status" {{ $attributes->class('flash rounded-xl bg-brand-soft px-4 py-3 text-sm font-semibold text-brand-dark') }}>{{ session('status') }}</p>
@endif
