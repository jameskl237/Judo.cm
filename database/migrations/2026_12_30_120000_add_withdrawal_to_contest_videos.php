<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Retrait sur demande (VID-10). La ligne reste : sans elle, le combat serait découpé de nouveau.
        Schema::table('contest_videos', function (Blueprint $table) {
            $table->timestamp('withdrawn_at')->nullable()->index();
            $table->foreignUlid('withdrawn_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('withdrawal_reason', 500)->nullable();
            // Le service vidéo a effacé l'extrait : même son adresse directe ne marche plus.
            $table->timestamp('clip_removed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contest_videos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('withdrawn_by_id');
            $table->dropIndex(['withdrawn_at']);
            $table->dropColumn(['withdrawn_at', 'withdrawal_reason', 'clip_removed_at']);
        });
    }
};
