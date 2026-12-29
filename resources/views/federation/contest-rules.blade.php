{{-- Règles de combat par catégorie d'âge (CMP-16). --}}
@php
    $fields = [
        'minutes' => __('Combat (min)'), 'golden_minutes' => __('Golden score (min)'), 'yuko_seconds' => __('Yuko (s)'), 'waza_ari_seconds' => __('Waza-ari (s)'), 'ippon_seconds' => __('Ippon (s)'), 'shido_limit' => __('Shido éliminatoire'),
    ];
@endphp
<form wire:submit="saveRules" class="card min-w-0">
    <h2 class="text-xl font-extrabold">{{ __('Règles de combat') }}</h2>
    <p class="mt-1 text-sm text-muted">{{ __('Une case vide suit la règle de la FIJ, affichée en gris. Un combat déjà commencé garde ses règles.') }}</p>
    <ul class="mt-3 mb-5 list-disc space-y-1 pl-5 text-sm text-muted">
        <li>{{ __('Combat : une case vide prend la durée réglée dans la compétition, 4 minutes au départ.') }}</li>
        <li>{{ __('Golden score : vide, il dure jusqu’au premier score. Avec une limite, ou 0 pour ne pas en faire, les arbitres désignent le vainqueur en cas d’égalité (hantei).') }}</li>
        <li>{{ __('Yuko, waza-ari et ippon : durée de l’immobilisation qui donne ce score.') }}</li>
    </ul>
    <x-form-errors name="rules" />
    <fieldset @disabled(! $editable) class="table-box">
        <table class="table-form">
            <thead class="eyebrow border-b border-line"><tr><th>{{ __('Catégorie d\'âge') }}</th>@foreach ($fields as $label) <th>{{ $label }}</th> @endforeach</tr></thead>
            <tbody class="divide-y divide-line">
                @foreach ($ages as $age)
                    <tr wire:key="{{ $age->id }}">
                        <th scope="row" class="cell-main text-left font-semibold">{{ __($age->name) }}</th>
                        @foreach ($fields as $field => $label)
                            @php($model = "rules.{$age->id}.{$field}")
                            <td data-label="{{ $label }}">
                                <input wire:model="{{ $model }}" inputmode="numeric" placeholder="{{ $defaults[$field] ?? ['minutes' => 4, 'golden_minutes' => '∞'][$field] }}" aria-label="{{ $label }}, {{ __($age->name) }}" class="input min-w-16" @error($model) aria-invalid="true" @enderror>
                                @error($model) <p class="mt-1 text-sm font-medium text-flag-red">{{ $message }}</p> @enderror
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </fieldset>
    @if ($editable) <div class="mt-6 flex justify-end"><button class="btn btn-primary" wire:loading.attr="disabled">{{ __('Enregistrer') }}</button></div> @endif
</form>
