<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Contenus techniques des experts (ACA-01 à ACA-03). Sans grade : pour tous les grades.
        Schema::create('learning_contents', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('author_id')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('grade_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('theme', 20);
            $table->string('title', 150);
            $table->text('description');
            // Vidéo ou document, d'après le fichier reçu.
            $table->string('type', 20)->nullable();
            $table->string('file')->nullable();
            $table->string('state', 20)->default('draft');
            $table->text('return_reason')->nullable();
            $table->foreignUlid('reviewed_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->timestamps();
            $table->index(['state', 'published_at']);
        });

        // L'envoi par morceaux sert aussi aux contenus.
        Schema::table('video_uploads', function (Blueprint $table) {
            $table->ulid('contest_id')->nullable()->change();
            $table->foreignUlid('learning_content_id')->nullable()->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('video_uploads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('learning_content_id');
        });
        Schema::dropIfExists('learning_contents');
    }
};
