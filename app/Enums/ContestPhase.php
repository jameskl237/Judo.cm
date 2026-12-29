<?php

namespace App\Enums;

enum ContestPhase: string
{
    case Pool = 'pool';
    case Bracket = 'bracket';
    case Repechage = 'repechage';
    case Bronze = 'bronze';
}
