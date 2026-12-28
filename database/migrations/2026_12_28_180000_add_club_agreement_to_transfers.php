<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transfers', function (Blueprint $table) {
            $table->timestamp('club_accepted_at')->nullable();
            $table->boolean('refused_by_club')->default(false);
        });

        // Les demandes en cours n'ont pas encore l'accord du club d'arrivée.
        DB::table('transfers')->where('status', 'pending')->update(['status' => 'awaiting_club']);
    }

    public function down(): void
    {
        DB::table('transfers')->where('status', 'awaiting_club')->update(['status' => 'pending']);
        Schema::table('transfers', fn (Blueprint $table) => $table->dropColumn(['club_accepted_at', 'refused_by_club']));
    }
};
