@props(['light' => false])
<span {{ $attributes->class('inline-flex items-center gap-3 text-2xl font-extrabold') }}>
    <svg viewBox="0 0 40 40" class="size-10 rounded-lg" aria-hidden="true">
        <g>
            <rect width="40" height="40" fill="#0d7a54" />
            <path fill="#007a5e" d="M0 37h13.3v3H0z" /><path fill="#ce1126" d="M13.3 37h13.4v3H13.3z" /><path fill="#fcd116" d="M26.7 37H40v3H26.7z" />
            <path fill="#fcd116" d="m20 11 2.4 5.8 6.2.5-4.7 4 1.4 6.1-5.3-3.3-5.3 3.3 1.4-6.1-4.7-4 6.2-.5z" />
        </g>
    </svg>
    <span>Judo<span class="{{ $light ? 'text-flag-yellow' : 'text-brand' }}">.cm</span></span>
</span>
