<form wire:submit="submit" class="space-y-5">
    <div>
        <h1 class="text-3xl font-extrabold">{{ __('Se connecter') }}</h1>
        <p class="mt-2 text-muted">{{ __('Utilisez l\'adresse e-mail ou le numéro de téléphone de votre compte.') }}</p>
    </div>
    <x-status />
    <x-field name="login" :label="__('E-mail ou téléphone')" icon="mail" autocomplete="username" autofocus required />
    <x-password :label="__('Mot de passe')" autocomplete="current-password" required />
    <div class="flex flex-wrap items-center justify-between gap-3">
        <x-checkbox name="remember">{{ __('Rester connecté') }}</x-checkbox>
        <a href="{{ route('password.request') }}" class="link text-sm">{{ __('Mot de passe oublié ?') }}</a>
    </div>
    <button class="btn btn-primary w-full" wire:loading.attr="disabled">{{ __('Se connecter') }}</button>
    <p class="flex gap-3 rounded-xl bg-warm px-4 py-3 text-sm text-warm-ink"><x-icon name="lock" /><span>{{ __('En cas d\'oubli, un code à 6 chiffres est envoyé à votre adresse e-mail pour choisir un nouveau mot de passe.') }}</span></p>
    <p class="text-center text-sm text-muted">{{ __('Pas encore de compte ?') }} <a href="{{ route('register') }}" class="link">{{ __('Créer un compte client') }}</a></p>
</form>
