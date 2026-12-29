<div class="max-w-4xl space-y-6">
    <x-page-header :title="__('Notifications')" :subtitle="$unread ? $unread.($unread > 1 ? ' '.__('non lues') : ' '.__('non lue')) : __('Tout est lu')">
        @if ($unread) <button type="button" wire:click="markAllRead" class="btn btn-light"><x-icon name="check" />{{ __('Tout marquer comme lu') }}</button> @endif
    </x-page-header>
    <section class="card">
        <ul class="divide-y divide-line">
            @forelse ($notifications as $notification)
                <li wire:key="{{ $notification->id }}" class="flex items-start gap-3 py-4 sm:gap-4">
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-brand-soft text-brand"><x-icon :name="$notification->data['icon'] ?? 'bell'" /></span>
                    <div class="flex min-w-0 flex-1 flex-wrap items-start gap-3">
                    <div class="min-w-0 flex-1 basis-52">
                        <p class="flex items-center gap-2 font-bold">{{ App\Notifications\Phrase::show($notification->data, 'title') }} @unless ($notification->read_at) <i class="size-2 shrink-0 rounded-full bg-brand" title="{{ __('Non lue') }}"></i> @endunless</p>
                        <p class="text-sm break-words whitespace-pre-line text-muted">{{ App\Notifications\Phrase::show($notification->data, 'body') }}</p>
                        <p class="mt-1 text-xs text-muted">{{ $notification->created_at->diffForHumans() }}</p>
                    </div>
                    @if ($notification->data['url'] ?? null)
                        <button type="button" wire:click="open('{{ $notification->id }}')" class="btn btn-light">{{ __('Ouvrir') }}</button>
                    @elseif (! $notification->read_at)
                        <button type="button" wire:click="open('{{ $notification->id }}')" class="btn btn-light">{{ __('Marquer lu') }}</button>
                    @endif
                    </div>
                </li>
            @empty
                <li class="py-10 text-center text-muted">{{ __('Aucune notification pour le moment.') }}</li>
            @endforelse
        </ul>
        <div class="mt-4">{{ $notifications->links() }}</div>
    </section>
</div>
