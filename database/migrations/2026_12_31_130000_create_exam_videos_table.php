<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Vidéos d'un passage de DAN (ACA-08) : d'un candidat, d'une de ses épreuves, ou du passage entier. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_videos', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('event_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('candidate_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUlid('exam_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUlid('uploaded_by_id')->constrained('users')->restrictOnDelete();
            $table->string('file');
            $table->timestamps();
        });

        Schema::table('video_uploads', function (Blueprint $table) {
            $table->foreignUlid('event_id')->nullable()->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('video_uploads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('event_id');
        });
        Schema::dropIfExists('exam_videos');
    }
};
