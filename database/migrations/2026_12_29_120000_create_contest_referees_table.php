<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Arbitres d'un combat (CMP-08). Place 1 : arbitre central ; 2 et 3 : juges.
        Schema::create('contest_referees', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('contest_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('position');
            $table->timestamps();
            $table->unique(['contest_id', 'position']);
            $table->unique(['contest_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contest_referees');
    }
};
