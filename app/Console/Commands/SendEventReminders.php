<?php

namespace App\Console\Commands;

use App\Services\Events\ReminderService;
use Illuminate\Console\Command;

class SendEventReminders extends Command
{
    protected $signature = 'evenements:rappels';

    protected $description = 'Envoie les rappels avant la date limite et le jour des événements (EVT-13)';

    public function handle(ReminderService $reminders): int
    {
        $this->info("Rappels envoyés : {$reminders->sendDue()}");

        return self::SUCCESS;
    }
}
