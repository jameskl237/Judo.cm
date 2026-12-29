<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** Niveau de compétition et ses points au classement national (ATH-06). */
#[Fillable(['name', 'points_1', 'points_2', 'points_3', 'points_5', 'points_7', 'valid_months', 'active', 'position'])]
class CompetitionLevel extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['points_1' => 'integer', 'points_2' => 'integer', 'points_3' => 'integer', 'points_5' => 'integer', 'points_7' => 'integer', 'valid_months' => 'integer', 'active' => 'boolean'];
    }

    /** Une place sans points au barème, comme la neuvième, n'en donne aucun. */
    public function pointsFor(int $place): int
    {
        return in_array($place, [1, 2, 3, 5, 7], true) ? $this->{"points_{$place}"} : 0;
    }
}
