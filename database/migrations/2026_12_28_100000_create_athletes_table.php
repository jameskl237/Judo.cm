<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // La catégorie d'âge n'est pas une colonne : elle se calcule depuis la date de naissance.
        Schema::create('athletes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('club_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('grade_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('weight_category_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('last_name', 100);
            $table->string('first_name', 100);
            $table->date('birth_date');
            $table->string('sex', 1);
            $table->string('photo_path')->nullable();
            // Loi n° 2024/017 : consentement daté, et celui d'un parent pour un mineur.
            $table->timestamp('consented_at');
            $table->string('guardian_name', 200)->nullable();
            $table->timestamp('guardian_consented_at')->nullable();
            $table->timestamps();
            $table->unique(['last_name', 'first_name', 'birth_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('athletes');
    }
};
