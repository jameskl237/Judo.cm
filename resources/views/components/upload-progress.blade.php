{{-- Dans un formulaire x-data="videoUpload(…)" : avancement et erreur de l'envoi. --}}
<div style="display: none" x-show="busy" role="status"><div class="h-3 overflow-hidden rounded-full bg-soft"><div class="h-full bg-brand transition-[width]" x-bind:style="`width: ${percent}%`"></div></div>
    <p class="mt-1.5 text-sm font-semibold" x-text="waiting ? @js(__('Connexion coupée. L’envoi reprendra tout seul…')) : percent === 100 ? @js(__('Mise en ligne…')) : @js(__('Envoi en cours, gardez cette page ouverte :')) + ' ' + percent + ' %'"></p></div>
<p style="display: none" x-show="error" x-text="error" role="alert" class="rounded-xl bg-rose p-4 text-sm font-medium text-rose-ink"></p>
