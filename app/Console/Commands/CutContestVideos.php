<?php

namespace App\Console\Commands;

use App\Services\Media\ContestVideoService;
use Illuminate\Console\Command;

class CutContestVideos extends Command
{
    protected $signature = 'videos:decouper';

    protected $description = 'Découpe la vidéo de chaque combat filmé et validé (VID-05)';

    public function handle(ContestVideoService $videos): int
    {
        $this->info("Vidéos découpées : {$videos->cutPending()}");

        return self::SUCCESS;
    }
}
