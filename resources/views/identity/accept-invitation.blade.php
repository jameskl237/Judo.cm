<div>
    @if ($user)
        <form wire:submit="submit" class="space-y-5">
            <div>
                <h1 class="text-3xl font-extrabold">{{ __('Bienvenue :first_name', ['first_name' => $user->first_name]) }}</h1>
                <p class="mt-2 text-muted">{{ __('Choisissez votre mot de passe pour activer le compte') }} <strong class="text-ink">{{ $user->email }}</strong>.</p>
            </div>
            <x-password :label="__('Mot de passe')" meter autocomplete="new-password" autofocus required />
            <x-checkbox name="consent">{{ __('J\'accepte que Judo.cm utilise mes données personnelles pour gérer mon compte.') }}</x-checkbox>
            <button class="btn btn-primary w-full" wire:loading.attr="disabled">{{ __('Activer mon compte') }}</button>
        </form>
    @else
        <h1 class="text-3xl font-extrabold">{{ __('Lien expiré') }}</h1>
        <p class="mt-2 text-muted">{{ __('Ce lien d\'activation a déjà servi ou n\'est plus valable. Demandez une nouvelle invitation à la fédération.') }}</p>
        <a href="{{ route('login') }}" class="btn btn-light mt-6">{{ __('Aller à la connexion') }}</a>
    @endif
</div>
