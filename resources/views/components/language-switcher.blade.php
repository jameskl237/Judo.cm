@props(['dark' => false])
@php
    $current = App\Enums\Language::current();
    // Une page obtenue par un formulaire ne se recharge pas : on revient à la précédente.
    $back = request()->isMethod('GET') ? request()->getRequestUri() : (parse_url(url()->previous(), PHP_URL_PATH) ?: '/');
@endphp
<details {{ $attributes->class('group relative shrink-0 print:hidden') }} x-data x-on:click.outside="$el.open = false" x-on:keydown.escape="$el.open = false">
    <summary @class(['flex h-11 min-w-11 cursor-pointer list-none items-center justify-center gap-1.5 rounded-xl border px-2.5 text-sm font-bold focus-visible:outline-2 focus-visible:outline-offset-2 [&::-webkit-details-marker]:hidden', 'border-line bg-white text-ink hover:bg-paper focus-visible:outline-brand' => ! $dark, 'border-white/40 bg-black/80 text-white hover:bg-white/20 focus-visible:outline-flag-yellow' => $dark])
        aria-label="{{ __('Langue') }} : {{ $current->label() }}" title="{{ __('Langue') }}"><x-icon name="globe" class="max-sm:hidden" /><span lang="{{ $current->value }}">{{ $current->short() }}</span></summary>
    <form method="POST" action="{{ route('language') }}" class="absolute right-0 z-40 mt-2 grid w-40 overflow-hidden rounded-xl border border-line bg-white py-1 text-base font-semibold text-ink normal-case shadow-lg">
        @csrf
        <input type="hidden" name="back" value="{{ $back }}">
        @foreach (App\Enums\Language::cases() as $language)
            <button name="language" value="{{ $language->value }}" lang="{{ $language->value }}" @if ($language === $current) aria-current="true" @endif
                class="px-4 py-2.5 text-left hover:bg-paper focus-visible:bg-paper aria-[current]:font-bold aria-[current]:text-brand-dark">{{ $language->label() }}</button>
        @endforeach
    </form>
</details>
