@props(['entry', 'from' => null, 'side'])
{{-- Bande d'un combattant, commune au pupitre et au tableau : nom, région, scores, shido et victoire. --}}
@php([$name, $blue] = [App\Services\Competition\DeskService::SIDES[$side], $side === 'blue'])
<section aria-label="{{ $name }}" @class(['band', 'band-blue' => $blue]) x-bind:class="showing('{{ $side }}', 'done') && 'won'">
    <template x-if="state.osaekomi?.side === '{{ $side }}'"><div class="gauge" aria-hidden="true"><i x-bind:style="wash"></i></div></template>
    <div class="who">
        <div class="name"><x-cm-flag style="width: 1.45em; height: .96em" /><b x-init="fit($el)">{{ $entry ? $entry->athlete->last_name.' '.$entry->athlete->first_name : App\Models\Contest::sourceLabel($from) }}</b></div>
        @if ($entry) <div class="region"><span title="{{ $entry->club->region->name }}">{{ $entry->club->region->code }}</span><small>{{ $entry->club->name }}<br>{{ $entry->club->region->name }}</small></div> @endif
    </div>
    <dl class="scores">
        @foreach (['ippon' => 'Ippon', 'waza_ari' => 'Waza-ari', 'yuko' => 'Yuko'] as $score => $label)
            <div><dt>{{ $label }}</dt><dd x-text="state.{{ $side }}.{{ $score }}">0</dd></div>
        @endforeach
    </dl>
    <div>
        <template x-if="state.{{ $side }}.forfeit || (out('{{ $side }}') && state.{{ $side }}.hansoku_make)"><span class="fault" x-text="state.{{ $side }}.forfeit ? 'Forfait' : 'Hansoku-make'"></span></template>
        <template x-if="!state.{{ $side }}.forfeit && !state.{{ $side }}.hansoku_make"><div class="cards" x-bind:class="out('{{ $side }}') && 'out'" role="img" x-bind:aria-label="state.{{ $side }}.shido + ' shido'">
            <template x-for="card in state.shido_limit"><i x-bind:class="card <= state.{{ $side }}.shido && 'on'"></i></template></div></template>
    </div>
    {{ $slot }}
    @if ($entry)
        <template x-if="showing('{{ $side }}', 'ippon')"><div class="win win-ippon" role="status" aria-label="Ippon, {{ $entry->person_name }}"><x-gold-light /><p class="win-word" aria-hidden="true">@foreach (str_split('IPPON') as $i => $letter)<span style="--i: {{ $i }}">{{ $letter }}</span>@endforeach</p></div></template>
        <template x-if="showing('{{ $side }}', 'winner')"><div class="win win-winner" role="status" aria-label="Vainqueur, {{ $entry->person_name }}"><p class="win-word" aria-hidden="true">@foreach (str_split('WINNER') as $i => $letter)<span style="--i: {{ $i }}">{{ $letter }}</span>@endforeach</p><p>{{ $entry->athlete->last_name }} {{ $entry->athlete->first_name }}</p></div></template>
        <template x-if="showing('{{ $side }}', 'done')"><span class="won-tag">Winner</span></template>
    @endif
</section>
