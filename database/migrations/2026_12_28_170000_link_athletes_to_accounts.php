<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Un compte ne peut être lié qu'à une seule fiche.
        Schema::table('athletes', fn (Blueprint $table) => $table->foreignUlid('user_id')->nullable()->unique()->constrained()->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('athletes', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropUnique(['user_id']);
            $table->dropColumn('user_id');
        });
    }
};
