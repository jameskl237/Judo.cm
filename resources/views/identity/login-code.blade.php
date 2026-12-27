<form wire:submit="submit" class="space-y-5">
    <div>
        <h1 class="text-3xl font-extrabold">Vérifiez vos e-mails</h1>
        <p class="mt-2 text-muted">Un code à 6 chiffres a été envoyé à <strong class="text-ink">{{ $email }}</strong>. Il reste valable 15 minutes.</p>
    </div>
    <x-status />
    <x-field name="code" label="Code à 6 chiffres" inputmode="numeric" autocomplete="one-time-code" maxlength="6" autofocus required class="text-center text-2xl font-bold tracking-[0.5em]" />
    @error('login') <p class="text-sm font-medium text-flag-red">{{ $message }}</p> @enderror
    <button class="btn btn-primary w-full" wire:loading.attr="disabled">Se connecter</button>
    <p class="text-sm text-muted">Pas reçu ? Regardez les courriers indésirables ou <button type="button" wire:click="resend" class="link">renvoyez le code</button>.</p>
    <p class="text-center"><a href="{{ route('login') }}" class="link text-sm">← Retour à la connexion</a></p>
</form>
