<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Un DAN ouvert dans un passage, avec ses conditions (ACA-04). Copiées à chaque passage : l'ancien garde les siennes.
        Schema::create('exam_grades', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('event_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('grade_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('min_age');
            // Mois dans le grade précédent, le jour du passage.
            $table->unsignedSmallInteger('min_months');
            $table->timestamps();
            $table->unique(['event_id', 'grade_id']);
        });

        // Pièces à déposer et épreuves à passer.
        Schema::create('exam_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('exam_grade_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('name', 100);
            $table->unsignedSmallInteger('position');
            $table->timestamps();
            $table->unique(['exam_grade_id', 'kind', 'name']);
        });

        // Le dossier (ACA-05) complète l'engagement : licence, frais et validation restent dans entries.
        Schema::create('candidates', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('entry_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignUlid('exam_grade_id')->constrained()->restrictOnDelete();
            $table->date('graded_on');
            $table->timestamps();
        });

        Schema::create('candidate_documents', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('candidate_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('exam_item_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('uploaded_by_id')->constrained('users')->restrictOnDelete();
            $table->string('file');
            $table->timestamps();
            $table->unique(['candidate_id', 'exam_item_id']);
        });

        // Une photo prise au téléphone dépasse la limite d'envoi du serveur : elle arrive par morceaux.
        Schema::table('video_uploads', function (Blueprint $table) {
            $table->foreignUlid('candidate_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUlid('exam_item_id')->nullable()->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('video_uploads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('exam_item_id');
            $table->dropConstrainedForeignId('candidate_id');
        });
        Schema::dropIfExists('candidate_documents');
        Schema::dropIfExists('candidates');
        Schema::dropIfExists('exam_items');
        Schema::dropIfExists('exam_grades');
    }
};
