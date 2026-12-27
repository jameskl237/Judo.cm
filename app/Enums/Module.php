<?php

namespace App\Enums;

/** Colonnes de la matrice des droits du cahier des charges. */
enum Module: string
{
    case Admin = 'admin';
    case Athletes = 'athletes';
    case Events = 'events';
    case Competition = 'competition';
    case Video = 'video';
    case Academy = 'academy';
    case Shop = 'shop';
}
