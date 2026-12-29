<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            // Tatamis, arbitres, horaires et repos (CMP-06). Vide : valeurs de ScheduleService.
            $table->json('contest_settings')->nullable();
            // Vide : répartition à faire, ou à refaire après un changement.
            $table->timestamp('contests_planned_at')->nullable();
        });

        Schema::table('event_categories', function (Blueprint $table) {
            // Vides : durée commune, et premier jour de l'événement.
            $table->unsignedTinyInteger('contest_minutes')->nullable();
            $table->date('contest_day')->nullable();
        });

        Schema::table('contests', function (Blueprint $table) {
            $table->unsignedTinyInteger('tatami')->nullable();
            $table->unsignedSmallInteger('running_order')->nullable();
            $table->timestamp('planned_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contests', fn (Blueprint $table) => $table->dropColumn(['tatami', 'running_order', 'planned_at']));
        Schema::table('event_categories', fn (Blueprint $table) => $table->dropColumn(['contest_minutes', 'contest_day']));
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn(['contest_settings', 'contests_planned_at']));
    }
};
