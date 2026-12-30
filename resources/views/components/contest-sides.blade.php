@props(['contest', 'links' => false])
{{-- Les deux combattants d'un combat et le vainqueur, une fois le résultat validé. --}}
@foreach (['white' => [__('Blanc'), 'bg-white'], 'blue' => [__('Bleu'), 'bg-blue-800']] as $side => [$color, $tone])
    @php($won = $contest->winner_entry_id === $contest->$side->id)
    <p class="mt-1 flex items-center gap-2"><i class="size-3 shrink-0 rounded-sm border border-muted/60 {{ $tone }}" aria-hidden="true"></i><span class="sr-only">{{ $color }} : </span>
        <span @class(['min-w-0', 'font-bold' => $won, 'text-muted' => ! $won])>@if ($links)<a href="{{ route('judokas.show', $contest->$side->athlete_id) }}" class="underline-offset-2 hover:underline">{{ $contest->$side->person_name }}</a>@else{{ $contest->$side->person_name }}@endif <span class="text-sm font-normal text-muted">{{ $contest->$side->club->name }}</span></span>
        @if ($won) <span class="ml-auto shrink-0 rounded bg-black px-1.5 py-0.5 text-xs font-bold text-white uppercase"><span class="sr-only">{{ __('Vainqueur :') }} </span>{{ $contest->win_reason->label() }}</span> @endif</p>
@endforeach
@unless ($contest->winner_entry_id) <p class="mt-1 text-sm font-semibold">{{ $contest->finished_at ? __('Aucun vainqueur') : __('Résultat en cours de correction') }}</p> @endunless
