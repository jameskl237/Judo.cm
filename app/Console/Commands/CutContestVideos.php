<?php

namespace App\Console\Commands;

use App\Services\Media\ContestVideoService;
use App\Services\Media\VideoStreamService;
use App\Services\Media\VideoUploadService;
use Illuminate\Console\Command;

class CutContestVideos extends Command
{
    protected $signature = 'videos:decouper';

    protected $description = 'Découpe la vidéo de chaque combat filmé et validé (VID-05), et efface les extraits retirés (VID-10) et les envois abandonnés (VID-08)';

    public function handle(ContestVideoService $videos, VideoUploadService $uploads, VideoStreamService $streams): int
    {
        $streams->refresh();
        $videos->removeClips();
        $uploads->purge();
        $this->info("Vidéos découpées : {$videos->cutPending()}");

        return self::SUCCESS;
    }
}
