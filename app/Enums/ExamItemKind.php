<?php

namespace App\Enums;

/** Ce qu'un passage de DAN demande : une pièce au dossier, ou une épreuve le jour même. */
enum ExamItemKind: string
{
    case Document = 'document';
    case Trial = 'trial';
}
