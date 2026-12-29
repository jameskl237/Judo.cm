<div class="space-y-6">
    <x-page-header :title="__('Bonjour :first_name', ['first_name' => auth()->user()->first_name])" :subtitle="$clubs->pluck('name')->implode(', ').($season ? ' '.__('· saison :season', ['season' => $season->name]) : '')">
        <a href="{{ route('athletes.create') }}" class="btn btn-light"><x-icon name="plus" />{{ __('Nouvel athlète') }}</a>
        <a href="{{ route('licences.create') }}" class="btn btn-primary"><x-icon name="plus" />{{ __('Nouvelle licence') }}</a>
    </x-page-header>
    <x-guide />
    <div class="grid grid-cols-2 gap-3 sm:gap-5 xl:grid-cols-4">
        <x-stat :label="__('Mes athlètes')" :value="$athletes" icon="users" tone="blue" :href="route('athletes')" />
        <x-stat :label="__('Licences à payer')" :value="$byStatus['requested']" icon="cash" tone="red" :href="route('licences', ['statut' => 'requested'])" />
        <x-stat :label="__('Chez la fédération')" :value="$byStatus['paid']" icon="clock" tone="yellow" :href="route('licences', ['statut' => 'paid'])" />
        <x-stat :label="__('Licences validées')" :value="$byStatus['validated']" icon="check" :href="route('licences', ['statut' => 'validated'])" />
    </div>
    @if ($byStatus['refused'])
        <a href="{{ route('licences', ['statut' => 'refused']) }}" class="flex items-center gap-3 rounded-2xl bg-rose p-4 font-semibold text-rose-ink"><x-icon name="alert" />{{ __(':refused :choice : corrigez le dossier puis représentez-le, sans repayer.', ['refused' => $byStatus['refused'], 'choice' => $byStatus['refused'] > 1 ? __('licences refusées') : __('licence refusée')]) }}</a>
    @endif
    <section class="card">
        <div class="flex items-baseline justify-between gap-3"><h2 class="text-lg font-extrabold">{{ __('Demandes en cours') }}</h2><a href="{{ route('licences') }}" class="link text-sm">{{ __('Tout voir') }}</a></div>
        <x-licence-queue :licences="$queue" :empty="__('Aucune demande en cours.')" />
    </section>
</div>
