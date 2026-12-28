<div class="max-w-2xl space-y-6">
    <div>
        <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">Vérifier une licence</h1>
        <p class="mt-1 text-muted">Pesée, accréditation ou contrôle sur place. Le QR code se scanne avec l'appareil photo du téléphone.</p>
    </div>
    <form wire:submit="check" class="card flex flex-wrap items-end gap-4">
        <div class="min-w-56 flex-1"><x-field name="number" label="N° de licence" placeholder="CMR-26-00001" autocomplete="off" /></div>
        <button class="btn btn-primary" wire:loading.attr="disabled">Vérifier</button>
    </form>
    @if ($checked !== null)
        <div wire:key="{{ $checked }}" role="status"><x-licence-check :$licence>Aucune licence ne porte le numéro {{ $checked }}.</x-licence-check></div>
    @endif
</div>
