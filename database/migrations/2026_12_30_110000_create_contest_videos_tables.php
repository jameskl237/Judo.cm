<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ce que le service vidéo enregistre d'un direct (VID-05). Reste après l'arrêt du direct ; une coupure en commence un autre.
        Schema::create('video_recordings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('event_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('tatami');
            $table->string('provider', 30);
            $table->string('provider_reference', 100);
            $table->dateTime('started_at');
            // Vide : la caméra filme encore.
            $table->dateTime('ended_at')->nullable();
            $table->timestamps();
            $table->index(['event_id', 'tatami', 'started_at']);
            $table->index(['provider', 'provider_reference']);
        });

        // La vidéo d'un combat, découpée dans l'enregistrement (VID-05, VID-06). Les athlètes se lisent dans le combat.
        Schema::create('contest_videos', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('contest_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignUlid('video_recording_id')->constrained()->restrictOnDelete();
            $table->string('provider', 30);
            $table->string('provider_reference', 100);
            $table->string('playback_url');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contest_videos');
        Schema::dropIfExists('video_recordings');
    }
};
