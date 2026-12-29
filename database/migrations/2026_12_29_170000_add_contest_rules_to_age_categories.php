<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('age_categories', function (Blueprint $table) {
            // Règles de combat de cette catégorie (CMP-16) : seulement ce qui diffère des règles communes.
            $table->json('contest_rules')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('age_categories', function (Blueprint $table) {
            $table->dropColumn('contest_rules');
        });
    }
};
