<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Scores et temps au moment de la validation (CMP-19) : ils classent les poules et s'affichent dans le tableau.
        Schema::table('contests', fn (Blueprint $table) => $table->json('result')->nullable());
    }

    public function down(): void
    {
        Schema::table('contests', fn (Blueprint $table) => $table->dropColumn('result'));
    }
};
