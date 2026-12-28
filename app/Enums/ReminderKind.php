<?php

namespace App\Enums;

/** Rappels automatiques d'un événement (EVT-13). */
enum ReminderKind: string
{
    /** Trois jours avant la date limite. */
    case Deadline = 'deadline';
    /** La veille de la date limite. */
    case LastCall = 'last_call';
    /** Le jour où l'événement commence. */
    case EventDay = 'event_day';
}
