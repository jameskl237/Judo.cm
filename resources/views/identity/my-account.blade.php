<div class="space-y-6">
    <x-page-header :title="__('Mon compte')" :subtitle="__('Profil et sécurité')" />
    <x-status />
    <div class="grid items-start gap-6 xl:grid-cols-2">
        <div class="space-y-6">
        <form wire:submit="saveProfile" class="card space-y-5">
            <h2 class="text-xl font-extrabold">{{ __('Informations') }}</h2>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-field name="last_name" :label="__('Nom')" required />
                <x-field name="first_name" :label="__('Prénom')" required />
                <x-field name="phone" :label="__('Téléphone')" type="tel" />
                <x-field name="position" :label="__('Fonction')" />
            </div>
            <p class="text-sm text-muted">{{ __('Adresse e-mail de connexion :') }} <strong class="text-ink">{{ $user->email }}</strong></p>
            <button class="btn btn-primary">{{ __('Enregistrer') }}</button>
        </form>
        <form wire:submit="savePhoto" class="card space-y-5">
            <div class="flex items-center gap-4"><x-athlete-photo :athlete="$user" size="size-16 text-xl" /><div><h2 class="text-xl font-extrabold">{{ __('Ma photo') }}</h2><p class="text-sm text-muted">{{ __('Elle figure sur vos badges d’événement.') }}</p></div></div>
            <x-field name="photo" :label="__('Nouvelle photo')" type="file" accept="image/jpeg,image/png,image/webp" :hint="__('JPG, PNG ou WebP, 2 Mo au plus.')" required />
            <button class="btn btn-light" wire:loading.attr="disabled">{{ __('Enregistrer la photo') }}</button>
        </form>
        </div>
        <section class="card space-y-6">
            <h2 class="text-xl font-extrabold">{{ __('Sécurité') }}</h2>
            <form wire:submit="changePassword" class="space-y-4">
                <x-password name="current_password" :label="__('Mot de passe actuel')" autocomplete="current-password" required />
                <x-password :label="__('Nouveau mot de passe')" meter autocomplete="new-password" required />
                <button class="btn btn-light">{{ __('Changer le mot de passe') }}</button>
            </form>
            <div class="flex items-center justify-between gap-4 border-t border-line pt-5">
                <div>
                    <p class="font-semibold">{{ __('Code par e-mail à la connexion') }}</p>
                    <p class="text-sm text-muted">{{ $user->isFederal() ? __('Obligatoire pour les comptes fédéraux') : __('Demandé sur chaque nouvel appareil') }}</p>
                </div>
                <button type="button" role="switch" aria-label="{{ __('Code par e-mail à la connexion') }}" aria-checked="{{ $user->requiresTwoFactor() ? 'true' : 'false' }}"
                    wire:click="toggleTwoFactor" @disabled($user->isFederal())
                    class="relative h-8 w-14 shrink-0 rounded-full bg-muted/40 transition after:absolute after:top-1 after:left-1 after:size-6 after:rounded-full after:bg-white after:transition aria-checked:bg-brand aria-checked:after:translate-x-6"></button>
            </div>
            <div class="flex items-center justify-between gap-4 border-t border-line pt-5">
                <div><p class="font-semibold">{{ __('Mes données personnelles') }}</p><p class="text-sm text-muted">{{ __('Télécharger une copie (loi 2024/017)') }}</p></div>
                <a href="{{ route('account.data') }}" class="btn btn-light">{{ __('Télécharger') }}</a>
            </div>
            <div class="border-t border-line pt-5">
                <h3 class="eyebrow mb-3">{{ __('Appareils connectés') }}</h3>
                <ul class="divide-y divide-line">
                    @foreach ($devices as $device)
                        <li wire:key="{{ $device['key'] }}" class="flex items-center justify-between gap-4 py-3">
                            <div>
                                <p class="font-semibold">{{ $device['name'] }}</p>
                                <p class="text-sm text-muted">{{ $device['current'] ? __('Cet appareil') : ($device['last_used']?->diffForHumans() ?? __('Pas encore utilisé')) }}</p>
                            </div>
                            @unless ($device['current'])
                                <button type="button" wire:click="disconnect('{{ $device['type'] }}', '{{ $device['key'] }}')" class="btn btn-light text-sm">{{ __('Déconnecter') }}</button>
                            @endunless
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    </div>
</div>
