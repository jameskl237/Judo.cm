<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Diplômes de DAN (ACA-09). Un diplôme retiré garde sa ligne : son QR code doit pouvoir le dire. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diplomas', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('candidate_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignUlid('grade_id')->constrained()->restrictOnDelete();
            // Rendu à l'athlète si la liste des admis est corrigée.
            $table->foreignUlid('previous_grade_id')->constrained('grades')->restrictOnDelete();
            $table->string('number', 20)->unique();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('diplomas');
    }
};
