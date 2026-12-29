@props(['code'])
@if ($code)
    <p class="flex gap-3 rounded-xl bg-sky px-4 py-3 text-sm text-sky-ink"><x-icon name="mail" /><span>{{ __('Mode test, aucun e-mail n\'est envoyé. Votre code :') }} <strong class="tracking-widest">{{ $code }}</strong></span></p>
@endif
