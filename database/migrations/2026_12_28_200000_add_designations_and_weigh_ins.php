<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Une désignation est un rôle limité à un événement : « Responsable de la pesée », par exemple.
        Schema::table('role_assignments', fn (Blueprint $table) => $table->string('position', 100)->nullable());

        // Une correction ajoute une ligne : la dernière compte, les autres restent.
        Schema::create('weigh_ins', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('entry_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('event_category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('weighed_by_id')->constrained('users')->restrictOnDelete();
            $table->decimal('weight_kg', 5, 2);
            $table->string('decision', 20);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weigh_ins');
        Schema::table('role_assignments', fn (Blueprint $table) => $table->dropColumn('position'));
    }
};
