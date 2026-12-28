<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Vide : engagement gratuit.
        Schema::table('events', fn (Blueprint $table) => $table->unsignedInteger('entry_fee')->nullable());

        // Copie du tarif : un changement ensuite ne touche pas les engagements déjà faits.
        Schema::table('entries', function (Blueprint $table) {
            $table->unsignedInteger('fee_amount')->nullable();
            $table->timestamp('paid_at')->nullable();
        });

        // Un seul paiement pour plusieurs engagements d'un club. La liste couverte ne change plus.
        Schema::create('entry_fees', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('event_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('club_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('amount');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('entry_entry_fee', function (Blueprint $table) {
            $table->foreignUlid('entry_fee_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('entry_id')->constrained()->restrictOnDelete();
            $table->primary(['entry_fee_id', 'entry_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entry_entry_fee');
        Schema::dropIfExists('entry_fees');
        Schema::table('entries', fn (Blueprint $table) => $table->dropColumn(['fee_amount', 'paid_at']));
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn('entry_fee'));
    }
};
