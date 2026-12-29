<div class="max-w-4xl space-y-6">
    <div>
        <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">{{ __('Inviter un compte') }}</h1>
        <p class="mt-1 text-muted">{{ __('La personne recevra un e-mail pour choisir son mot de passe. Le lien reste valable 72 heures.') }}</p>
    </div>
    <form wire:submit="submit" class="card space-y-6">
        <h2 class="eyebrow">{{ __('Identité') }}</h2>
        <div class="grid gap-5 sm:grid-cols-2">
            <x-field name="last_name" :label="__('Nom')" required />
            <x-field name="first_name" :label="__('Prénom')" required />
            <x-field name="email" :label="__('Adresse e-mail')" type="email" required />
            <x-field name="phone" :label="__('Téléphone (facultatif)')" type="tel" />
            <x-field name="position" :label="__('Fonction (facultatif)')" />
        </div>
        <h2 class="eyebrow">{{ __('Rôles') }}</h2>
        <div><x-role-picker :$assignable /></div>
        <x-checkbox name="two_factor">{{ __('Exiger un code envoyé par e-mail à chaque nouvel appareil (toujours actif pour les rôles fédéraux)') }}</x-checkbox>
        <div class="flex justify-between gap-3">
            <a href="{{ route('accounts') }}" class="btn btn-light">{{ __('Annuler') }}</a>
            <button class="btn btn-primary" wire:loading.attr="disabled">{{ __('Envoyer l\'invitation') }}</button>
        </div>
    </form>
</div>
