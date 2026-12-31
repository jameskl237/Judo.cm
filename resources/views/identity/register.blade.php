<form wire:submit="submit" class="space-y-5">
    <div>
        <h1 class="text-3xl font-extrabold">{{ __('Créer un compte client') }}</h1>
        <p class="mt-2 text-muted">{{ __('Il sert à acheter dans la boutique et à suivre vos commandes.') }} {{ __('Les comptes de club, d\'arbitre et de staff sont créés par la fédération.') }}</p>
    </div>
    <div class="grid gap-5 sm:grid-cols-2">
        <x-field name="last_name" :label="__('Nom')" autocomplete="family-name" required />
        <x-field name="first_name" :label="__('Prénom')" autocomplete="given-name" required />
    </div>
    <x-field name="email" :label="__('Adresse e-mail')" type="email" autocomplete="email" required />
    <x-field name="phone" :label="__('Téléphone (facultatif)')" type="tel" autocomplete="tel" />
    <x-password :label="__('Mot de passe')" meter autocomplete="new-password" required />
    <x-checkbox name="consent">{{ __('J\'accepte que Judo.cm utilise mes données personnelles pour gérer mon compte.') }}</x-checkbox>
    <button class="btn btn-primary w-full" wire:loading.attr="disabled">{{ __('Créer mon compte') }}</button>
    <p class="text-center"><a href="{{ route('login') }}" class="link text-sm">{{ __('← Retour à la connexion') }}</a></p>
</form>
