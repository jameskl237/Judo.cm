<?php

namespace App\Enums;

enum ContestState: string
{
    case Pending = 'pending';
    /** Un seul combattant : il passe sans combattre. */
    case Bye = 'bye';
}
