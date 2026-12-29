<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Critères de tirage de la compétition (CMP-01). Vide : valeurs du cahier de conception.
        Schema::table('events', fn (Blueprint $table) => $table->json('draw_settings')->nullable());

        // Graine, critères et engagés suffisent à refaire le même tableau en cas de contestation.
        Schema::create('draws', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('event_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('event_category_id')->constrained()->restrictOnDelete();
            $table->string('format', 20);
            $table->string('status', 20)->index();
            $table->string('seed', 32);
            $table->json('settings');
            $table->json('entrants');
            $table->json('warnings');
            $table->string('fingerprint', 64)->nullable();
            $table->foreignUlid('drawn_by_id')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('published_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('published_at')->nullable();
            // Un tirage retiré reste en base avec son motif.
            $table->foreignUlid('withdrawn_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('withdrawn_at')->nullable();
            $table->string('withdrawal_reason', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('contests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('draw_id')->constrained()->cascadeOnDelete();
            // Vide : exempt, aucun combat à disputer.
            $table->unsignedSmallInteger('number')->nullable();
            $table->string('phase', 20);
            $table->string('pool', 2)->nullable();
            // Tableau : nombre de places du tour (2 : finale, 4 : demi-finales). Poule : numéro du tour.
            $table->unsignedSmallInteger('round');
            $table->unsignedSmallInteger('position');
            $table->foreignUlid('white_entry_id')->nullable()->constrained('entries')->restrictOnDelete();
            $table->foreignUlid('blue_entry_id')->nullable()->constrained('entries')->restrictOnDelete();
            // D'où vient le combattant : « winner:3 », « loser:3 » ou « pool:A:1 ».
            $table->string('white_from', 20)->nullable();
            $table->string('blue_from', 20)->nullable();
            $table->string('state', 20);
            $table->foreignUlid('winner_entry_id')->nullable()->constrained('entries')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['draw_id', 'phase', 'pool', 'round', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contests');
        Schema::dropIfExists('draws');
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn('draw_settings'));
    }
};
