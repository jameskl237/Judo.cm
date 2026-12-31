<?php

namespace App\Models;

use App\Enums\TrialResult;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** Résultat d'un candidat à une épreuve. Aucun champ en affectation de masse : tout passe par ExamResultService. */
class CandidateResult extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['result' => TrialResult::class];
    }
}
