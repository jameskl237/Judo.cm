<?php

namespace App\Console\Commands;

use App\Services\Media\ContestVideoService;
use Illuminate\Console\Command;

class CutContestVideos extends Command
{
    protected $signature = 'videos:decouper';

    protected $description = 'Découpe la vidéo de chaque combat filmé et validé (VID-05), et efface les extraits retirés (VID-10)';

    public function handle(ContestVideoService $videos): int
    {
        $videos->removeClips();
        $this->info("Vidéos découpées : {$videos->cutPending()}");

        return self::SUCCESS;
    }
}
