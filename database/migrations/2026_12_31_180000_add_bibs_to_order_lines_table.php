<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Dossard commandé pour un athlète engagé, avec le nom à imprimer (BOU-06). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_lines', function (Blueprint $table) {
            $table->foreignUlid('entry_id')->nullable()->constrained()->nullOnDelete();
            $table->string('printed', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('order_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('entry_id');
            $table->dropColumn('printed');
        });
    }
};
