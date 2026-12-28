@props(['initials', 'size' => 'size-10 text-sm'])
@php($tones = ['bg-brand-soft text-brand-dark', 'bg-warm text-warm-ink', 'bg-rose text-rose-ink', 'bg-sky text-sky-ink', 'bg-violet-100 text-violet-800'])
<span aria-hidden="true" {{ $attributes->class([$size, $tones[crc32($initials) % 5], 'grid shrink-0 place-items-center rounded-full font-bold']) }}>{{ $initials }}</span>
