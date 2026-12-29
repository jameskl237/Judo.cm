<?php

namespace App\Enums;

enum ContestState: string
{
    case Pending = 'pending';
    case InProgress = 'in_progress';
    /** Résultat confirmé au pupitre. */
    case Finished = 'finished';
    /** Un seul combattant : il passe sans combattre. */
    case Bye = 'bye';
}
