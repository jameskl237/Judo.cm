<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Catalogue de la boutique (BOU-01). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name', 120);
            $table->string('kind', 20)->index();
            $table->text('description')->nullable();
            // Chemins privés, la première photo en couverture.
            $table->json('photos');
            $table->boolean('visible')->default(false);
            $table->timestamps();
        });

        // Une ligne par taille et couleur, chacune avec son prix en FCFA. Vide : le produit n'en a pas.
        Schema::create('product_variants', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('product_id')->constrained()->cascadeOnDelete();
            $table->string('size', 40)->default('');
            $table->string('color', 40)->default('');
            $table->unsignedInteger('price');
            $table->boolean('available')->default(true);
            $table->unsignedSmallInteger('position');
            $table->timestamps();
            $table->index(['product_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('products');
    }
};
