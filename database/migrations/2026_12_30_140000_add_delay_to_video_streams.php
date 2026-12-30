<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Retard de l'image sur la salle : le score incrusté attend autant (VID-04).
        Schema::table('video_streams', fn (Blueprint $table) => $table->unsignedTinyInteger('delay_seconds')->default(8));
    }

    public function down(): void
    {
        Schema::table('video_streams', fn (Blueprint $table) => $table->dropColumn('delay_seconds'));
    }
};
