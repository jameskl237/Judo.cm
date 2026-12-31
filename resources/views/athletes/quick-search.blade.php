<form action="{{ route('athletes') }}" role="search" x-data x-on:suggestion-chosen="$el.submit()" class="hidden w-64 md:block">
    <x-search name="q" :placeholder="__('Rechercher un athlète…')" :label="__('Rechercher un athlète dans mes fiches')" :$suggestions />
</form>
