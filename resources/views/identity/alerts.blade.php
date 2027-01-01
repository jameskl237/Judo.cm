<div wire:poll.15s role="status" class="pointer-events-none fixed inset-x-3 bottom-24 z-40 grid gap-3 sm:left-auto sm:w-96 lg:right-6 lg:bottom-6 print:hidden">
    @foreach ($alerts as $alert)
        <section wire:key="{{ $alert->id }}" class="pointer-events-auto rounded-2xl border border-brand bg-surface p-4 shadow-lg">
            <div class="flex items-start gap-3"><span class="grid size-10 shrink-0 place-items-center rounded-xl bg-brand-soft text-brand"><x-icon :name="$alert->data['icon'] ?? 'bell'" /></span>
                <div class="min-w-0 flex-1"><p class="font-bold">{{ App\Notifications\Phrase::show($alert->data, 'title') }}</p><p class="line-clamp-3 text-sm break-words text-muted">{{ App\Notifications\Phrase::show($alert->data, 'body') }}</p></div>
                <button type="button" wire:click="close('{{ $alert->id }}')" aria-label="{{ __('Fermer') }}" title="{{ __('Fermer') }}" class="-mt-2 -mr-2 grid size-11 shrink-0 place-items-center rounded-lg text-muted hover:bg-paper"><x-icon name="close" /></button></div>
            @if ($alert->data['url'] ?? null) <button type="button" wire:click="open('{{ $alert->id }}')" class="btn btn-primary mt-3 w-full">{{ __('Voir') }}</button> @endif
        </section>
    @endforeach
</div>
