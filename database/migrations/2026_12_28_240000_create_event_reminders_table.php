<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_reminders', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('event_id')->constrained()->restrictOnDelete();
            $table->string('kind', 20);
            // Date limite ou date de début visée : si la fédération la reporte, un nouveau rappel part.
            $table->date('target_date');
            $table->unsignedInteger('recipients_count')->default(0);
            $table->timestamp('created_at');
            $table->unique(['event_id', 'kind', 'target_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_reminders');
    }
};
