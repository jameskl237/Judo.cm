{{-- Clubs ou régions classés par médailles (ATH-07). --}}
<div class="max-w-md"><label for="season" class="mb-1.5 block text-sm font-semibold">{{ __('Saison') }}</label>
    <select id="season" wire:model.live="season" class="input">
        @foreach ($seasons as $option) <option value="{{ $option->id }}">{{ $option->name }}</option> @endforeach
        <option value="{{ App\Livewire\Competition\Rankings::ALL }}">{{ __('Toutes les saisons') }}</option>
    </select></div>
<section class="card" wire:key="{{ $view }}-{{ $season }}">
    @if ($delegations->isEmpty())
        <p class="py-6 text-center text-muted">{{ __('Aucune médaille pour cette saison.') }}</p>
    @else
        <table class="w-full text-left">
            <caption class="sr-only">{{ $view === 'clubs' ? __('Classement des clubs') : __('Classement des régions') }}</caption>
            <thead class="border-b border-line text-xs font-bold text-muted sm:text-sm"><tr>
                <th scope="col" class="w-8 py-2 text-center"><span class="sr-only">{{ __('Rang') }}</span></th><th scope="col" class="px-2 py-2">{{ $view === 'clubs' ? __('Club') : __('Région') }}</th>
                @foreach ([__('Or'), __('Argent'), __('Bronze'), __('Total')] as $label) <th scope="col" class="w-12 px-1 py-2 text-center sm:w-20">{{ $label }}</th> @endforeach
            </tr></thead>
            <tbody class="divide-y divide-line">
                @foreach ($delegations as $row)
                    <tr wire:key="{{ $view }}-{{ $row['name'] }}">
                        <td class="py-3 text-center text-lg font-extrabold tabular-nums">{{ $row['rank'] }}</td>
                        <th scope="row" class="px-2 py-3 leading-tight font-bold">{{ $row['name'] }}</th>
                        @foreach ([1, 2, 3] as $place) <td @class(['px-1 py-3 text-center text-lg tabular-nums', 'font-extrabold' => $row['counts'][$place], 'text-muted' => ! $row['counts'][$place]])>{{ $row['counts'][$place] }}</td> @endforeach
                        <td class="px-1 py-3 text-center text-lg tabular-nums">{{ $row['counts'][1] + $row['counts'][2] + $row['counts'][3] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="mt-3 text-sm text-muted">{{ __('L’or compte d’abord, puis l’argent, puis le bronze. À égalité, les 5es et 7es places départagent.') }}</p>
    @endif
</section>
