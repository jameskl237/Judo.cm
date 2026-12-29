<form wire:submit="submit" class="space-y-5">
    <div>
        <span class="mb-5 grid size-14 place-items-center rounded-2xl bg-brand-soft text-brand"><x-icon name="mail" class="size-7!" /></span>
        <h1 class="text-3xl font-extrabold">{{ __('Vérifiez vos e-mails') }}</h1>
        <p class="mt-2 text-muted">{{ __('Si ce compte existe, un code à 6 chiffres a été envoyé à son adresse e-mail. Il reste valable 15 minutes.') }}</p>
    </div>
    <x-dev-code :code="$devCode" />
    <x-code-input />
    <x-password :label="__('Nouveau mot de passe')" meter autocomplete="new-password" required />
    <button class="btn btn-primary w-full" wire:loading.attr="disabled">{{ __('Enregistrer et se connecter') }}</button>
    <p class="text-sm text-muted">{{ __('Pas reçu ? Regardez les courriers indésirables ou') }} <a href="{{ route('password.request') }}" class="link">{{ __('demandez un autre code') }}</a>.</p>
</form>
