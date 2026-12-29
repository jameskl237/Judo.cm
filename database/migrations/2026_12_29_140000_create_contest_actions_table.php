<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contests', function (Blueprint $table) {
            // Règles figées au premier ordre : changer un réglage ne change pas un combat commencé.
            $table->json('rules')->nullable();
            $table->string('win_reason', 20)->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->foreignUlid('confirmed_by_id')->nullable()->constrained('users')->restrictOnDelete();
        });

        // Journal du combat (CMP-10 à CMP-14) : rien ne s'y modifie, une erreur s'annule par une nouvelle ligne.
        Schema::create('contest_actions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('contest_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->string('type', 20);
            // white ou blue : celui qui marque, immobilise ou est pénalisé.
            $table->string('side', 5)->nullable();
            // Heure du serveur, au millième, et temps de combat à cet instant.
            $table->dateTime('occurred_at', 3);
            $table->unsignedInteger('clock_ms');
            $table->boolean('golden')->default(false);
            $table->foreignUlid('operator_id')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('cancels_id')->nullable()->unique()->constrained('contest_actions')->restrictOnDelete();
            $table->string('idempotency_key', 64);
            $table->timestamp('created_at')->nullable();
            $table->unique(['contest_id', 'sequence']);
            $table->unique(['contest_id', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contest_actions');
        Schema::table('contests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('confirmed_by_id');
            $table->dropColumn(['rules', 'win_reason', 'finished_at']);
        });
    }
};
