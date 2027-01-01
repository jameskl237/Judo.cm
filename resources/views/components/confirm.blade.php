{{-- Validation définitive d'une action : remplace les boîtes de dialogue du navigateur. Ouvert par resources/js/confirm.js. --}}
<dialog id="confirm" aria-labelledby="confirm-title" aria-describedby="confirm-text" class="m-auto w-[min(92vw,28rem)] rounded-3xl border border-line bg-surface p-6 text-ink shadow-2xl backdrop:bg-black/60 print:hidden"
    data-confirm="{{ __('Confirmer') }}" data-expired="{{ __('La page a expiré. Rechargez-la, puis recommencez.') }}" data-reload="{{ __('Recharger la page') }}"
    data-leave="{{ __('Quitter cette page ? La vidéo en cours d’envoi sera coupée.') }}" data-leave-action="{{ __('Quitter la page') }}">
    <h2 id="confirm-title" class="text-xl font-extrabold"></h2>
    <p id="confirm-text" class="mt-2 text-muted"></p>
    <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
        <button type="button" data-answer="no" class="btn btn-light">{{ __('Annuler') }}</button>
        <button type="button" data-answer="yes" class="btn"></button>
    </div>
</dialog>
