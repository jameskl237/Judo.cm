<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Résultats par épreuve d'un passage de DAN, et publication des admis (ACA-07). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('candidate_results', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('candidate_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('exam_item_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('recorded_by_id')->constrained('users')->restrictOnDelete();
            $table->string('result', 20);
            $table->timestamps();
            $table->unique(['candidate_id', 'exam_item_id']);
        });

        Schema::table('exam_grades', function (Blueprint $table) {
            $table->timestamp('published_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('exam_grades', function (Blueprint $table) {
            $table->dropColumn('published_at');
        });
        Schema::dropIfExists('candidate_results');
    }
};
