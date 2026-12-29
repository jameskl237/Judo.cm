<?php

namespace App\Services\Competition;

use App\Enums\ContestPhase;
use App\Enums\DrawFormat;
use App\Models\Contest;
use App\Models\Draw;
use App\Models\Entry;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Feuille de tirage à imprimer, dessinée en SVG sur le modèle des feuilles officielles de la fédération :
 * tableau à gauche, lignes à compléter, repêchage et résultats en bas. Une unité vaut un millimètre.
 */
class DrawSheet
{
    public const WIDTH = 194;

    public const HEIGHT = 224;

    /** Au-delà, le tableau continue sur une autre feuille. */
    private const LINES = 32;

    private const POOLS = ['A' => '#e6e6ff', 'B' => '#e3f5ea', 'C' => '#fde3e3', 'D' => '#fdf8d8'];

    private string $svg = '';

    private ?Entry $champion = null;

    /** @var array<string, int> */
    private array $seeds = [];

    /** @var list<array{place: int, entry: Entry}> les places déjà définitives */
    private array $places = [];

    public function __construct(private ProgressService $progress, private ResultsService $results) {}

    /** Médaille d'or ou de bronze dans un cadre de 24 sur 32 ; en gris tant que le vainqueur n'est pas connu. */
    public static function medal(bool $won, bool $bronze = false): string
    {
        [$green, $red, $yellow] = $won ? ['#007a5e', '#ce1126', '#fcd116'] : ['#ddd', '#ccc', '#ddd'];
        [$edge, $disc, $ink] = match (true) {
            ! $won => ['#bbb', '#f3f3f3', '#999'],
            $bronze => ['#8a4b1f', '#d9965f', '#4f2608'],
            default => ['#b8860b', '#ffd43b', '#7a5600'],
        };

        return '<path d="M4 0h5.4l5 14H9z" fill="'.$green.'"/><path d="M20 0h-5.4l-5 14H15z" fill="'.$yellow.'"/><path d="M9.4 0h5.2L12 7.3z" fill="'.$red.'"/>'
            .'<circle cx="12" cy="21" r="10" fill="'.$disc.'" stroke="'.$edge.'" stroke-width="1.4"/><circle cx="12" cy="21" r="7.3" fill="none" stroke="'.$edge.'" stroke-width=".7"/>'
            .'<text x="12" y="24.8" font-size="10.5" font-weight="800" text-anchor="middle" fill="'.$ink.'">'.($bronze ? 3 : 1).'</text>';
    }

    /** @return list<string> le contenu SVG de chaque page */
    public function pages(Draw $draw): array
    {
        $this->seeds = $draw->seeds();
        $this->champion = $this->progress->champion($draw);
        $this->places = $this->results->standing($draw)['places'];
        $pages = $draw->contests->contains('phase', ContestPhase::Pool) ? $this->poolPages($draw) : [];

        if ($draw->format === DrawFormat::Walkover) {
            $this->box(20, 60, 154, 20, '#fff');
            $this->name($draw->contests->first()->white, 26, 72, 142, 5);
            $this->text(97, 95, __('Seul athlète pesé : vainqueur sans combat'), 4, anchor: 'middle');
            $this->winner($this->champion, 62, 132, 70);
            $pages[] = $this->flush();
        } elseif ($draw->rounds()->isNotEmpty()) {
            array_push($pages, ...$this->bracketPages($draw));
        }

        return $pages;
    }

    /** @return list<string> */
    private function bracketPages(Draw $draw): array
    {
        $rounds = $draw->rounds()->map(fn (Collection $contests) => $contests->keyBy('position'));
        $size = $rounds->keys()->first();
        $pages = [];
        $labels = $size >= 8 && $draw->format === DrawFormat::Elimination;

        if ($size > self::LINES) {
            $blocks = intdiv($size, self::LINES);
            for ($block = 0; $block < $blocks; $block++) {
                $this->bracket($rounds, $size, self::LINES, $block, 0, 218, $labels ? $size : null);
                $pages[] = $this->flush();
            }
            $size = $blocks;
        }

        $bottom = $draw->contests->contains('phase', ContestPhase::Bronze);
        $this->bracket($rounds, $size, $size, 0, 0, $bottom ? 152 : 180, $labels && $size >= 8 ? $size : null);
        if ($bottom) {
            $this->repechage($draw, 162);
        }
        $this->results($draw, 158);
        $pages[] = $this->flush();

        return $pages;
    }

    /**
     * Une partie du tableau, du tour $size jusqu'au vainqueur de ses $lines places.
     *
     * @param  Collection<int, Collection<int, Contest>>  $rounds
     * @param  ?int  $labelled  nombre total de places, si les quarts A à D s'affichent
     */
    private function bracket(Collection $rounds, int $size, int $lines, int $block, float $top, float $height, ?int $labelled): void
    {
        [$boxLeft, $boxRight] = [10.0, 72.0];
        $step = min(19, $height / $lines);
        $gap = min(3, $step * .22);
        $columns = (int) log($lines, 2);
        $column = (self::WIDTH - 4 - $boxRight) / $columns;
        $font = min(3.4, $step * .55);

        if ($labelled) {
            $perPool = intdiv($labelled, 4);
            foreach (array_keys(self::POOLS) as $i => $pool) {
                $from = $i * $perPool - $block * $lines;
                $until = $from + $perPool;
                if ($until > 0 && $from < $lines) {
                    [$y, $h] = [$top + max(0, $from) * $step + $gap, (min($lines, $until) - max(0, $from)) * $step - 2 * $gap];
                    $this->svg .= sprintf('<path d="M8 %1$.2fv%2$.2fh-4q-4 -%3$.2f 0 -%2$.2fz" fill="%4$s" stroke="#222" stroke-width=".4"/>', $y, $h, $h / 2, self::POOLS[$pool]);
                    $this->svg .= sprintf('<text transform="translate(6.6 %.2f) rotate(-90)" text-anchor="middle" font-size="4" font-weight="700">%s</text>', $y + $h / 2, e(__('Poule :pool', ['pool' => $pool])));
                }
            }
        }

        $centers = [];
        for ($i = 0; $i < $lines / 2; $i++) {
            $contest = $rounds[$size][$block * $lines / 2 + $i + 1];
            $y = $top + 2 * $i * $step;
            $this->box($boxLeft, $y + $gap, $boxRight - $boxLeft, 2 * ($step - $gap), '#fff');
            $this->svg .= sprintf('<path d="M%.2f %.2fh%.2fv%.2fq0 1 -1 1h-%.2fq-1 0 -1 -1z" fill="#eaeaff" stroke="#222" stroke-width=".25"/>', $boxLeft, $y + $step, $boxRight - $boxLeft, $step - $gap - 1, $boxRight - $boxLeft - 2);
            foreach ([[$contest->white, $contest->white_from, .5 * ($step + $gap)], [$contest->blue, $contest->blue_from, 1.5 * $step - .5 * $gap]] as [$entry, $from, $offset]) {
                $this->side($entry, $from, $boxLeft + 2, $y + $offset + $font * .35, $boxRight - $boxLeft - 5.5, $font);
            }
            $centers[] = $y + $step;
        }

        $half = ($step - $gap) / 2;
        for ($round = $size, $x = $boxRight; count($centers) > 0; $round = intdiv($round, 2), $x += $column) {
            $next = [];
            $count = count($centers);
            foreach ($centers as $i => $y) {
                $contest = $rounds[$round][$block * $count + $i + 1];
                $end = $x + $column;
                if (! $contest->isBye()) {
                    $this->line($x + .8, $y - $half, $x + .8, $y + $half, .9, '#777');
                }
                $this->line($x + ($contest->isBye() ? 0 : .8), $y, $end + ($count > 1 ? .8 : 0), $y);
                $this->number($contest, $x + .8, $y);
                if ($round === 2) {
                    $this->winner($this->champion, $x + 4, $y, $column - 4);
                }
                if ($round !== 2 && $contest->isBye() && $contest->white) {
                    $this->text($x + 2, $y - 1, Str::upper(Str::before($contest->white->athlete->last_name, ' ')), min(2.8, $font), 600, width: $column - 5.5);
                }
                if ($i % 2 === 1) {
                    $next[] = ($centers[$i - 1] + $y) / 2;
                }
            }
            $half = $count > 1 ? ($centers[1] - $centers[0]) / 2 : 0;
            $centers = $next;
        }
    }

    /** La dernière ligne : médaille et nom au-dessus, « Winner » et club en dessous. Vide, elle se complète à la main. */
    private function winner(?Entry $entry, float $x, float $y, float $width, bool $bronze = false, ?string $label = null): void
    {
        $center = $x + $width / 2;
        $this->svg .= sprintf('<g transform="translate(%.2f %.2f) scale(.36)">%s</g>', $center - 4.32, $y - 17.5, self::medal($entry !== null, $bronze));
        $this->line($x, $y, $x + $width, $y, .5);
        $this->text($center, $y + 4.6, Str::upper($label ?? __('Winner')), $bronze ? 3 : 3.6, 800, 'middle', match (true) {
            $entry === null => '#777',
            $bronze => '#7a3f12',
            default => '#7a5600',
        }, $width);
        if ($entry) {
            $this->text($center, $y - 1.4, $this->fullName($entry), min($bronze ? 3.6 : 4.2, $width * .13), 800, 'middle', width: $width - 3);
            $this->text($center, $y + ($bronze ? 7.8 : 8.2), $entry->club->name, 2.6, color: '#555', anchor: 'middle', width: $width);
        }
    }

    private function fullName(Entry $entry): string
    {
        return Str::upper($entry->athlete->last_name).' '.$entry->athlete->first_name;
    }

    private function repechage(Draw $draw, float $top): void
    {
        $this->line(0, $top - 5, 130, $top - 5, .5);
        $this->svg .= sprintf('<path d="M8 %1$.2fv54h-4q-4 -27 0 -54z" fill="#eee" stroke="#222" stroke-width=".4"/>', $top);
        $hasRepechage = $draw->contests->contains('phase', ContestPhase::Repechage);
        $this->svg .= sprintf('<text transform="translate(6.6 %.2f) rotate(-90)" text-anchor="middle" font-size="4" font-weight="700">%s</text>', $top + 27, $hasRepechage ? __('Repêchage') : __('Bronze'));

        foreach ([1, 2] as $half) {
            $y = $top + ($half - 1) * 28;
            $first = $draw->contests->where('phase', ContestPhase::Repechage)->firstWhere('position', $half);
            $bronze = $draw->contests->where('phase', ContestPhase::Bronze)->firstWhere('position', $half);

            if ($first) {
                $this->entrance($first->white, $first->white_from, 12, $y + 5, 38);
                $this->entrance($first->blue, $first->blue_from, 12, $y + 14, 38);
                $this->line(50.8, $y + 5, 50.8, $y + 14, .9, '#777');
                $this->line(50.8, $y + 9.5, 91, $y + 9.5);
                $this->number($first, 50.8, $y + 9.5);
            } elseif ($bronze) {
                $this->entrance($bronze->white, $bronze->white_from, 53, $y + ($bronze->isBye() ? 14.75 : 9.5), 38);
            }

            if ($bronze?->isBye()) {
                $this->line(91, $y + 14.75, 95, $y + 14.75);
                $this->winner($bronze->victor(), 95, $y + 14.75, 35, bronze: true, label: __('Bronze sans combat'));
            } elseif ($bronze) {
                $this->entrance($bronze->blue, $bronze->blue_from, 53, $y + 20, 38);
                $this->line(91.8, $y + 9.5, 91.8, $y + 20, .9, '#777');
                $this->line(91.8, $y + 14.75, 95, $y + 14.75);
                $this->winner($bronze->victor(), 95, $y + 14.75, 35, bronze: true);
                $this->number($bronze, 91.8, $y + 14.75);
            }
        }
    }

    private function entrance(?Entry $entry, ?string $from, float $x, float $y, float $width): void
    {
        $this->side($entry, $from, $x + 1, $y - 1, $width - 2, 2.8, short: true);
        $this->line($x, $y, $x + $width, $y);
    }

    /** Le classement final : chaque place s'inscrit dès qu'elle est définitive. Vide, elle se remplit à la main. */
    private function results(Draw $draw, float $top): void
    {
        $count = count($draw->entrants);
        $places = array_slice(match (true) {
            $draw->format !== DrawFormat::Elimination => [1, 2, 3, 3],
            $draw->contests->where('phase', ContestPhase::Repechage)->isNotEmpty() => [1, 2, 3, 3, 5, 5, 7, 7],
            $draw->contests->where('phase', ContestPhase::Bronze)->contains(fn (Contest $contest): bool => ! $contest->isBye()) => [1, 2, 3, 3, 5, 5],
            default => [1, 2, 3, 3],
        }, 0, $count);
        $known = collect($this->places)->groupBy('place');
        $this->box(137, $top + 5, 55, 53, '#fff');
        $this->svg .= sprintf('<path d="M145 %.2fh39v9h-39z" fill="#eee" stroke="#222" stroke-width=".4"/>', $top);
        $this->text(164.5, $top + 6.2, __('Résultats'), 5, 700, 'middle');
        foreach ($places as $i => $place) {
            $y = $top + 15.5 + $i * 5.4;
            $this->text(141, $y, "{$place}.", 3, 700);
            $this->line(147, $y + .6, 189, $y + .6, .2, '#999');
            if ($entry = $known->get($place)?->shift()['entry'] ?? null) {
                $this->text(147, $y, $this->fullName($entry), 3, 700, width: 42);
            }
        }
    }

    /** @return list<string> */
    private function poolPages(Draw $draw): array
    {
        $pages = [];
        $y = 0;

        foreach ($draw->contests->where('phase', ContestPhase::Pool)->groupBy('pool')->sortKeys() as $pool => $contests) {
            $contests = $contests->sortBy('number')->values();
            $people = $contests->flatMap(fn (Contest $contest): array => [$contest->white, $contest->blue])->unique('id')->sortBy('person_name', SORT_NATURAL | SORT_FLAG_CASE)->values();
            $row = $people->count() > 5 ? 7 : 8;
            $perColumn = (int) ceil($contests->count() / 2);
            $height = 10 + ($people->count() + 1) * $row + 6 + $perColumn * 6 + 8;

            if ($y > 0 && $y + $height > self::HEIGHT) {
                $pages[] = $this->flush();
                $y = 0;
            }

            $color = array_values(self::POOLS)[(ord($pool) - 65) % 4];
            $this->text(0, $y + 6, $draw->format === DrawFormat::Pool ? __('Poule unique') : __('Poule :pool', ['pool' => $pool]), 5, 700);
            $this->poolTable($people, $contests, $y + 10, $row, $color, $draw->format === DrawFormat::Pool ? collect($this->places)->pluck('place', 'entry.id')->all() : []);
            $top = $y + 10 + ($people->count() + 1) * $row + 6;
            $spacing = min(6, (self::HEIGHT - $top) / $perColumn);
            foreach ($contests as $i => $contest) {
                [$x, $line] = [intdiv($i, $perColumn) * 98, $top + ($i % $perColumn) * $spacing];
                $this->svg .= sprintf('<rect x="%.2f" y="%.2f" width="38" height="5" fill="#fff" stroke="#999" stroke-width=".2"/><rect x="%.2f" y="%.2f" width="38" height="5" fill="#eaeaff" stroke="#999" stroke-width=".2"/>', $x + 9, $line, $x + 47, $line);
                $this->text($x + 3.5, $line + 3.6, (string) $contest->number, 3, 700, 'middle');
                $this->name($contest->white, $x + 10, $line + 3.5, 36, 2.6, short: true);
                $this->name($contest->blue, $x + 48, $line + 3.5, 36, 2.6, short: true);
                $this->line($x + 86.5, $line + 4.8, $x + 95, $line + 4.8, .2, '#999');
            }
            $y += $height;
        }

        if ($draw->format === DrawFormat::Pool) {
            if ($y + 28 > self::HEIGHT) {
                $pages[] = $this->flush();
                $y = 0;
            }
            $this->winner($this->champion, 62, $y + 18, 70);
        }

        return [...$pages, $this->flush()];
    }

    /**
     * Chacun contre tous : le numéro du combat, à remplacer par le résultat.
     *
     * @param  Collection<int, Entry>  $people
     * @param  Collection<int, Contest>  $contests
     * @param  array<string, int>  $places  place finale de chaque engagement, dans une poule unique terminée
     */
    private function poolTable(Collection $people, Collection $contests, float $top, float $row, string $color, array $places): void
    {
        $count = $people->count();
        $name = max(62, self::WIDTH - 8 - 3 * 13 - $count * 16);
        $cell = (self::WIDTH - 8 - $name - 3 * 13) / $count;
        $columns = [8, $name, ...array_fill(0, $count, $cell), 13, 13, 13];
        $heads = ['N°', __('Judoka'), ...range(1, $count), __('Vict.'), __('Points'), __('Place')];
        $middle = $row / 2 + 1.1;
        $this->svg .= sprintf('<rect x="0" y="%.2f" width="%d" height="%.2f" fill="%s"/>', $top, self::WIDTH, $row, $color);

        for ($x = 0, $i = 0; $i < count($columns); $x += $columns[$i++]) {
            $this->text($i === 1 ? $x + 2 : $x + $columns[$i] / 2, $top + $middle, (string) $heads[$i], 3, 700, $i === 1 ? 'start' : 'middle');
            $this->line($x, $top, $x, $top + ($count + 1) * $row, .25);
            foreach ($people as $n => $entry) {
                $y = $top + ($n + 1) * $row;
                $opponent = $people->get($i - 2);
                if ($i === 0) {
                    $this->text($x + 4, $y + $middle, (string) ($n + 1), 3, 700, 'middle');
                } elseif ($i === 1) {
                    $this->name($entry, $x + 2, $y + $middle, $name - 4, 3);
                } elseif ($i - 2 === $n) {
                    $this->svg .= sprintf('<rect x="%.2f" y="%.2f" width="%.2f" height="%.2f" fill="#333"/>', $x, $y, $cell, $row);
                } elseif ($opponent && $i - 2 < $count) {
                    $contest = $contests->first(fn (Contest $contest): bool => in_array($entry->id, [$contest->white_entry_id, $contest->blue_entry_id], true)
                        && in_array($opponent->id, [$contest->white_entry_id, $contest->blue_entry_id], true));
                    $this->text($x + 1, $y + 2.6, (string) $contest?->number, 2, color: '#777');
                } elseif ($i === $count + 4 && isset($places[$entry->id])) {
                    $this->text($x + $columns[$i] / 2, $y + $middle, (string) $places[$entry->id], 3.4, 800, 'middle');
                }
            }
        }
        $this->line(self::WIDTH, $top, self::WIDTH, $top + ($count + 1) * $row, .25);
        for ($n = 0; $n <= $count + 1; $n++) {
            $this->line(0, $top + $n * $row, self::WIDTH, $top + $n * $row, .25);
        }
    }

    private function side(?Entry $entry, ?string $from, float $x, float $y, float $width, float $size, bool $short = false): void
    {
        if ($entry) {
            $this->name($entry, $x, $y, $width, $size, $short);
        } elseif ($from) {
            $this->text($x, $y, Contest::sourceLabel($from), $size * .85, color: '#777', width: $width);
        }
    }

    /** « NGO Jean », tête de série et club à droite. Un nom trop long est resserré, jamais coupé. */
    private function name(Entry $entry, float $x, float $y, float $width, float $size, bool $short = false): void
    {
        $person = $entry->athlete;
        $first = $short ? Str::upper(Str::substr($person->first_name, 0, 1)).'.' : $person->first_name;
        $club = $entry->club->acronym ?: $entry->club->name;
        $clubWidth = min($width * .34, $this->measure($club, $size * .8));
        $seed = $this->seeds[$entry->id] ?? null;
        $tag = $seed ? $size * 1.9 : 0;
        $this->text($x, $y, Str::upper($person->last_name).' '.$first, $size, 600, width: $width - $clubWidth - $tag - 1);
        $this->text($x + $width, $y, $club, $size * .8, color: '#555', anchor: 'end', width: $clubWidth);
        if ($seed) {
            $this->svg .= sprintf('<rect x="%.2f" y="%.2f" width="%.2f" height="%.2f" rx=".4" fill="#ce1126"/>', $x + $width - $clubWidth - $tag, $y - $size * .85, $tag - .6, $size * 1.1);
            $this->text($x + $width - $clubWidth - $tag / 2 - .3, $y - $size * .05, __('TS:seed', ['seed' => $seed]), $size * .75, 700, 'middle', '#fff');
        }
    }

    private function number(Contest $contest, float $x, float $y): void
    {
        if ($contest->number) {
            $this->svg .= sprintf('<circle cx="%.2f" cy="%.2f" r="2.7" fill="#fff" stroke="#222" stroke-width=".35"/>', $x, $y);
            $this->text($x, $y + 1.05, (string) $contest->number, $contest->number > 99 ? 2.4 : 3, 600, 'middle');
        }
    }

    private function box(float $x, float $y, float $width, float $height, string $fill): void
    {
        $this->svg .= sprintf('<rect x="%.2f" y="%.2f" width="%.2f" height="%.2f" rx="1" fill="%s" stroke="#222" stroke-width=".4"/>', $x, $y, $width, $height, $fill);
    }

    private function line(float $x1, float $y1, float $x2, float $y2, float $width = .3, string $color = '#222'): void
    {
        $this->svg .= sprintf('<line x1="%.2f" y1="%.2f" x2="%.2f" y2="%.2f" stroke="%s" stroke-width="%.2f"/>', $x1, $y1, $x2, $y2, $color, $width);
    }

    private function text(float $x, float $y, string $text, float $size, int $weight = 400, string $anchor = 'start', string $color = '#111', ?float $width = null): void
    {
        $fit = $width !== null && $this->measure($text, $size) > $width ? sprintf(' textLength="%.2f" lengthAdjust="spacingAndGlyphs"', $width) : '';
        $this->svg .= sprintf('<text x="%.2f" y="%.2f" font-size="%.2f" font-weight="%d" text-anchor="%s" fill="%s"%s>%s</text>', $x, $y, $size, $weight, $anchor, $color, $fit, e($text));
    }

    /** Largeur estimée, un peu large pour ne jamais déborder. */
    private function measure(string $text, float $size): float
    {
        return array_sum(array_map(fn (string $char): float => match (true) {
            // Un caractère japonais occupe un carré entier.
            mb_strwidth($char) === 2 => 1.0,
            str_contains(' .,-\'iljtfI', $char) => .36,
            Str::upper($char) === $char => .74,
            default => .6,
        }, mb_str_split($text))) * $size;
    }

    private function flush(): string
    {
        [$svg, $this->svg] = [$this->svg, ''];

        return $svg;
    }
}
