<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Barème du classement national (ATH-06) : les points de chaque place, et combien de mois ils comptent.
        Schema::create('competition_levels', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name', 50)->unique();
            foreach ([1, 2, 3, 5, 7] as $place) {
                $table->unsignedSmallInteger("points_{$place}");
            }
            $table->unsignedTinyInteger('valid_months')->default(12);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        // Vide : la compétition ne donne aucun point.
        Schema::table('events', fn (Blueprint $table) => $table->foreignUlid('competition_level_id')->nullable()->constrained()->restrictOnDelete());
    }

    public function down(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->dropConstrainedForeignId('competition_level_id'));
        Schema::dropIfExists('competition_levels');
    }
};
