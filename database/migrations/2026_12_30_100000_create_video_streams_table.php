<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Direct vidéo (VID-01) : une adresse d'envoi par tatami, donnée par le service vidéo.
        Schema::create('video_streams', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('event_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('tatami');
            $table->string('provider', 30);
            $table->string('provider_reference', 100);
            $table->string('rtmp_url');
            // Chiffrées : avec elles, n'importe qui pourrait diffuser à la place de la caméra.
            $table->text('stream_key');
            $table->text('srt_url')->nullable();
            $table->string('playback_url');
            // Vide tant que le service ne reçoit pas l'image.
            $table->timestamp('live_since')->nullable();
            $table->timestamps();
            $table->unique(['event_id', 'tatami']);
            $table->unique(['provider', 'provider_reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_streams');
    }
};
