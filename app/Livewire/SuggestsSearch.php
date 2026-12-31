<?php

namespace App\Livewire;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Propositions sous le champ de recherche : des éléments que l'écran peut déjà montrer à cette personne. */
trait SuggestsSearch
{
    /**
     * Choisir une proposition met son libellé dans la recherche : la recherche de l'écran doit donc le retrouver.
     *
     * @return iterable<array{label: ?string, hint: ?string}>
     */
    abstract protected function suggest(string $term): iterable;

    /** @return Collection<int, array{label: string, hint: ?string}> */
    protected function suggestions(): Collection
    {
        $term = Str::squish($this->search);

        return Str::length($term) < 2 ? collect() : collect($this->suggest($term))->filter(fn (array $row): bool => filled($row['label']))->unique('label')->take(8)->values();
    }

    /** Chaque mot cherché est dans le texte, sans tenir compte des accents ni des majuscules. */
    protected static function matches(?string $text, string $term): bool
    {
        return Str::containsAll(Str::ascii((string) $text), explode(' ', Str::ascii($term)), true);
    }
}
