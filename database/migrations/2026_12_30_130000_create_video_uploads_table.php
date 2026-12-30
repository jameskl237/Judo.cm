<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Vidéo filmée hors direct (VID-08) : ni enregistrement du tatami, ni heure de fin.
        Schema::table('contest_videos', function (Blueprint $table) {
            $table->ulid('video_recording_id')->nullable()->change();
            $table->dateTime('ends_at')->nullable()->change();
            $table->foreignUlid('uploaded_by_id')->nullable()->constrained('users')->restrictOnDelete();
        });

        // Envoi en cours, morceau par morceau. La ligne et son fichier disparaissent à la fin, ou après un jour sans nouvelle.
        Schema::create('video_uploads', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('contest_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedBigInteger('size');
            $table->timestamps();
            $table->index('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_uploads');
        Schema::table('contest_videos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('uploaded_by_id');
            $table->ulid('video_recording_id')->nullable(false)->change();
            $table->dateTime('ends_at')->nullable(false)->change();
        });
    }
};
