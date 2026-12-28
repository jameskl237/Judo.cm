<div>
    @if ($paginator->hasPages())
        @php($button = 'grid h-10 min-w-10 place-items-center rounded-xl border border-line bg-white px-3 text-sm font-semibold text-muted hover:bg-paper disabled:opacity-40')
        @php($page = $paginator->getPageName())
        <nav aria-label="Pages" class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-muted">{{ $paginator->firstItem() }} à {{ $paginator->lastItem() }} sur {{ $paginator->total() }}</p>
            <div class="flex flex-wrap gap-2">
                <button type="button" wire:click="previousPage('{{ $page }}')" @disabled($paginator->onFirstPage()) aria-label="Page précédente" class="{{ $button }}">‹</button>
                @foreach ($elements as $element)
                    @if (is_string($element)) <span class="{{ $button }}">…</span> @endif
                    @if (is_array($element))
                        @foreach ($element as $number => $url)
                            @if ($number === $paginator->currentPage())
                                <span aria-current="page" class="grid h-10 min-w-10 place-items-center rounded-xl bg-brand px-3 text-sm font-bold text-white">{{ $number }}</span>
                            @else
                                <button type="button" wire:key="page-{{ $page }}-{{ $number }}" wire:click="gotoPage({{ $number }}, '{{ $page }}')" aria-label="Page {{ $number }}" class="{{ $button }}">{{ $number }}</button>
                            @endif
                        @endforeach
                    @endif
                @endforeach
                <button type="button" wire:click="nextPage('{{ $page }}')" @disabled(! $paginator->hasMorePages()) aria-label="Page suivante" class="{{ $button }}">›</button>
            </div>
        </nav>
    @endif
</div>
