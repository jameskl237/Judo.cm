<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Judokas favoris d'un compte (ATH-09). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('athlete_follows', function (Blueprint $table) {
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('athlete_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['user_id', 'athlete_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('athlete_follows');
    }
};
