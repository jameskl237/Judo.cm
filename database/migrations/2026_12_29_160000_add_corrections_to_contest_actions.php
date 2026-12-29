<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contest_actions', function (Blueprint $table) {
            // Correction (CMP-14) : la décision qui remplace celle de cancels_id ; vide si elle est retirée.
            $table->string('decision', 20)->nullable();
            // Résultat rouvert : l'ancien résultat et le motif.
            $table->string('note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contest_actions', function (Blueprint $table) {
            $table->dropColumn(['decision', 'note']);
        });
    }
};
