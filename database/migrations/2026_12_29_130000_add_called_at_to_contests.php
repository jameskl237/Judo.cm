<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Heure de l'appel (CMP-09). Le dernier combat appelé d'un tatami est celui en cours.
        Schema::table('contests', fn (Blueprint $table) => $table->timestamp('called_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('contests', fn (Blueprint $table) => $table->dropColumn('called_at'));
    }
};
