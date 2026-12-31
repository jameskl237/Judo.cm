<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Commandes de la boutique (BOU-02). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('number', 20)->unique();
            $table->foreignUlid('user_id')->constrained()->restrictOnDelete();
            // Null : pour soi. Sinon, la commande groupée d'un club.
            $table->foreignUlid('club_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('amount');
            $table->string('status', 20)->index();
            $table->string('note', 500)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        // Nom et prix figés à la commande : le catalogue peut changer ensuite.
        Schema::create('order_lines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('order_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('variant', 90)->default('');
            $table->unsignedInteger('price');
            $table->unsignedSmallInteger('quantity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_lines');
        Schema::dropIfExists('orders');
    }
};
