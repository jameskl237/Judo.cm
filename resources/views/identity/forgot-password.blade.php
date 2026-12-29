<form wire:submit="submit" class="space-y-5">
    <div>
        <span class="mb-5 grid size-14 place-items-center rounded-2xl bg-brand-soft text-brand"><x-icon name="lock" class="size-7!" /></span>
        <h1 class="text-3xl font-extrabold">{{ __('Mot de passe oublié') }}</h1>
        <p class="mt-2 text-muted">{{ __('Un code à 6 chiffres sera envoyé à l\'adresse e-mail de votre compte.') }}</p>
    </div>
    <x-field name="login" :label="__('E-mail ou téléphone')" icon="mail" autocomplete="username" autofocus required />
    <button class="btn btn-primary w-full" wire:loading.attr="disabled">{{ __('Recevoir le code') }}</button>
    <p class="text-center"><a href="{{ route('login') }}" class="link text-sm">{{ __('← Retour à la connexion') }}</a></p>
</form>
