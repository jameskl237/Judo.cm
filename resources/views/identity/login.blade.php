<form wire:submit="submit" class="space-y-5">
    <div>
        <h1 class="text-3xl font-extrabold">Se connecter</h1>
        <p class="mt-2 text-muted">Utilisez l'adresse e-mail ou le numéro de téléphone de votre compte.</p>
    </div>
    <x-status />
    <x-field name="login" label="E-mail ou téléphone" autocomplete="username" autofocus required />
    <x-field name="password" label="Mot de passe" type="password" autocomplete="current-password" required />
    <div class="flex flex-wrap items-center justify-between gap-3">
        <x-checkbox name="remember">Rester connecté</x-checkbox>
        <a href="{{ route('password.request') }}" class="link text-sm">Mot de passe oublié ?</a>
    </div>
    <button class="btn btn-primary w-full" wire:loading.attr="disabled">Se connecter</button>
    <p class="text-center text-sm text-muted">Pas encore de compte ? <a href="{{ route('register') }}" class="link">Créer un compte</a></p>
</form>
