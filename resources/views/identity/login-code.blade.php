<form wire:submit="submit" class="space-y-5">
    <div>
        <span class="mb-5 grid size-14 place-items-center rounded-2xl bg-brand-soft text-brand"><x-icon name="mail" class="size-7!" /></span>
        <h1 class="text-3xl font-extrabold">Vérifiez vos e-mails</h1>
        <p class="mt-2 text-muted">Un code à 6 chiffres a été envoyé à <strong class="text-ink">{{ $email }}</strong>. Il reste valable 15 minutes.</p>
    </div>
    <x-status />
    <x-dev-code :code="$devCode" />
    <x-code-input />
    @error('login') <p class="text-sm font-medium text-flag-red">{{ $message }}</p> @enderror
    <button class="btn btn-primary w-full" wire:loading.attr="disabled">Se connecter</button>
    <p class="text-sm text-muted">Pas reçu ? Regardez les courriers indésirables ou <button type="button" wire:click="resend" class="link">renvoyez le code</button>.</p>
    <p class="text-center"><a href="{{ route('login') }}" class="link text-sm">← Retour à la connexion</a></p>
</form>
