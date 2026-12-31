<?php

namespace App\Models;

use App\Enums\ExamItemKind;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** Pièce ou épreuve d'un DAN. Aucun champ en affectation de masse : tout passe par ExamService. */
class ExamItem extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kind' => ExamItemKind::class];
    }
}
