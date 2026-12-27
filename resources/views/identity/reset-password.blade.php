<form wire:submit="submit" class="space-y-5">
    <div>
        <h1 class="text-3xl font-extrabold">Vérifiez vos e-mails</h1>
        <p class="mt-2 text-muted">Si ce compte existe, un code à 6 chiffres a été envoyé à son adresse e-mail. Il reste valable 15 minutes.</p>
    </div>
    <x-field name="code" label="Code à 6 chiffres" inputmode="numeric" autocomplete="one-time-code" maxlength="6" autofocus required class="text-center text-2xl font-bold tracking-[0.5em]" />
    <x-field name="password" label="Nouveau mot de passe" type="password" autocomplete="new-password" hint="10 caractères au moins, avec des lettres et des chiffres." required />
    <button class="btn btn-primary w-full" wire:loading.attr="disabled">Enregistrer et se connecter</button>
    <p class="text-sm text-muted">Pas reçu ? Regardez les courriers indésirables ou <a href="{{ route('password.request') }}" class="link">demandez un autre code</a>.</p>
</form>
