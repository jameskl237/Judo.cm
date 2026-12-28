<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seasons', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name', 20)->unique();
            $table->date('starts_on')->unique();
            $table->date('ends_on')->unique();
            $table->timestamps();
        });

        // Les tarifs sont propres à une saison : préparer la suivante ne change pas l'actuelle.
        Schema::create('fees', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('season_id')->constrained()->restrictOnDelete();
            $table->string('type', 30);
            $table->unsignedInteger('amount')->default(0);
            $table->boolean('active')->default(false);
            $table->timestamps();
            $table->unique(['season_id', 'type']);
        });

        Schema::create('age_categories', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name', 50)->unique();
            $table->unsignedTinyInteger('min_age');
            $table->unsignedTinyInteger('max_age')->nullable();
            $table->boolean('ranked')->default(false);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('weight_categories', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('age_category_id')->constrained()->restrictOnDelete();
            $table->string('sex', 1);
            $table->unsignedSmallInteger('limit_kg');
            // Faux : « -73 kg » ; vrai : « +100 kg ».
            $table->boolean('is_over')->default(false);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['age_category_id', 'sex', 'limit_kg', 'is_over'], 'weight_categories_unique');
        });

        Schema::create('grades', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name', 30)->unique();
            $table->string('belt', 30);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('regions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('code', 5)->unique();
            $table->string('name', 50)->unique();
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        // Le responsable n'est pas une colonne : c'est le rôle « club_manager » dont le périmètre est ce club.
        Schema::create('clubs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('region_id')->constrained()->restrictOnDelete();
            $table->string('name', 120)->unique();
            $table->string('acronym', 10)->nullable();
            $table->string('city', 80);
            $table->string('address')->nullable();
            $table->date('founded_on')->nullable();
            $table->string('dojo', 120)->nullable();
            $table->unsignedTinyInteger('tatami_count')->nullable();
            $table->string('logo_path')->nullable();
            $table->boolean('active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['clubs', 'regions', 'grades', 'weight_categories', 'age_categories', 'fees', 'seasons'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
