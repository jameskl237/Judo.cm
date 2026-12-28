<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('type', 20);
            $table->string('title', 150);
            $table->foreignUlid('region_id')->constrained()->restrictOnDelete();
            $table->string('city', 80);
            $table->string('venue', 120)->nullable();
            $table->date('starts_on')->index();
            $table->date('ends_on');
            // Vide : un événement sans engagement. Le jour indiqué est encore ouvert.
            $table->date('entry_deadline')->nullable();
            $table->foreignUlid('min_grade_id')->nullable()->constrained('grades')->restrictOnDelete();
            $table->text('description')->nullable();
            $table->string('status', 20)->index();
            $table->string('cancellation_reason', 500)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('entries_published_at')->nullable();
            $table->timestamps();
        });

        // Copie des paramètres : une modification des listes ne change pas un événement déjà créé.
        Schema::create('event_categories', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('event_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('weight_category_id')->constrained()->restrictOnDelete();
            $table->string('age_name', 50);
            $table->unsignedSmallInteger('min_age');
            $table->unsignedSmallInteger('max_age')->nullable();
            $table->string('sex', 1);
            $table->unsignedSmallInteger('limit_kg');
            $table->boolean('is_over');
            $table->unsignedInteger('position');
            $table->timestamps();
            $table->unique(['event_id', 'weight_category_id']);
        });

        Schema::create('entries', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('event_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('event_category_id')->nullable()->constrained()->restrictOnDelete();
            // Le club qui engage : il ne change pas si l'athlète est transféré ensuite.
            $table->foreignUlid('club_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('athlete_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUlid('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('function', 20);
            $table->string('status', 20)->index();
            $table->string('withdrawal_reason', 500)->nullable();
            $table->timestamp('video_consented_at');
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['event_id', 'athlete_id']);
            $table->unique(['event_id', 'user_id', 'function']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entries');
        Schema::dropIfExists('event_categories');
        Schema::dropIfExists('events');
    }
};
