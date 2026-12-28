<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Le titulaire est un athlète, ou le compte d'un coach ou d'un arbitre.
        Schema::create('licences', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('number', 20)->nullable()->unique();
            $table->foreignUlid('season_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('club_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('athlete_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUlid('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('function', 20);
            // Montant figé à la demande : un changement de tarif ne le modifie pas.
            $table->unsignedInteger('amount');
            $table->string('status', 20)->index();
            $table->string('refusal_reason', 500)->nullable();
            $table->timestamp('validated_at')->nullable();
            $table->timestamps();
            $table->unique(['season_id', 'athlete_id']);
            $table->unique(['season_id', 'user_id', 'function']);
        });

        // Ni numéro de téléphone ni donnée de compte mobile ici (conception, chapitre 10).
        Schema::create('payments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('payable_type', 30);
            $table->ulid('payable_id');
            $table->foreignUlid('payer_id')->constrained('users')->restrictOnDelete();
            $table->string('idempotency_key', 100)->nullable();
            $table->unsignedInteger('amount');
            $table->string('operator', 20);
            $table->string('provider', 30);
            $table->string('provider_reference', 100)->nullable();
            $table->string('status', 20)->index();
            $table->string('receipt_number', 20)->nullable()->unique();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
            $table->index(['payable_type', 'payable_id']);
            $table->unique(['payer_id', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('licences');
    }
};
