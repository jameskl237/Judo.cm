<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transfers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('athlete_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('from_club_id')->constrained('clubs')->restrictOnDelete();
            $table->foreignUlid('to_club_id')->constrained('clubs')->restrictOnDelete();
            $table->string('status', 20)->index();
            // Demandé par le club d'origine, ou par la fédération sans son accord enregistré.
            $table->boolean('requested_by_club');
            $table->string('refusal_reason', 500)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        // Le club payeur est figé : la licence peut ensuite suivre l'athlète ailleurs.
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignUlid('payer_club_id')->nullable()->constrained('clubs')->restrictOnDelete();
        });

        DB::table('payments')->where('payable_type', 'licence')->update([
            'payer_club_id' => DB::table('licences')->whereColumn('licences.id', 'payments.payable_id')->select('club_id'),
        ]);
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropConstrainedForeignId('payer_club_id'));
        Schema::dropIfExists('transfers');
    }
};
