<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// EVT-13, chaque heure de 7 h à 20 h. Chaque rappel ne part qu'une fois : les passages suivants rattrapent un arrêt du serveur.
Schedule::command('evenements:rappels')->timezone('Africa/Douala')->cron('0 7-20 * * *')->withoutOverlapping();

// VID-05 : chaque combat filmé a sa vidéo peu après son résultat.
Schedule::command('videos:decouper')->everyMinute()->withoutOverlapping();
