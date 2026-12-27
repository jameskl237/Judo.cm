<div>
    @if ($user)
        <form wire:submit="submit" class="space-y-5">
            <div>
                <h1 class="text-3xl font-extrabold">Bienvenue {{ $user->first_name }}</h1>
                <p class="mt-2 text-muted">Choisissez votre mot de passe pour activer le compte <strong class="text-ink">{{ $user->email }}</strong>.</p>
            </div>
            <x-field name="password" label="Mot de passe" type="password" autocomplete="new-password" hint="10 caractères au moins, avec des lettres et des chiffres." autofocus required />
            <x-checkbox name="consent">J'accepte que Judo.cm utilise mes données personnelles pour gérer mon compte.</x-checkbox>
            <button class="btn btn-primary w-full" wire:loading.attr="disabled">Activer mon compte</button>
        </form>
    @else
        <h1 class="text-3xl font-extrabold">Lien expiré</h1>
        <p class="mt-2 text-muted">Ce lien d'activation a déjà servi ou n'est plus valable. Demandez une nouvelle invitation à la fédération.</p>
        <a href="{{ route('login') }}" class="btn btn-light mt-6">Aller à la connexion</a>
    @endif
</div>
