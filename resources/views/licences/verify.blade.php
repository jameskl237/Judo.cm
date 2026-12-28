@component('layouts.public', ['title' => 'Vérifier une licence'])
    <div class="mx-auto max-w-xl">
        <x-licence-check :$licence>Ce QR code n'a pas été délivré par la fédération, ou l'adresse a été modifiée.</x-licence-check>
    </div>
@endcomponent
