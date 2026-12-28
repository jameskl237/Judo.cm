<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Vide : le président n'accepte ni surclassement ni sous-classement pour cet événement.
        Schema::table('events', fn (Blueprint $table) => $table->unsignedInteger('category_change_fee')->nullable());

        // La limite de la catégorie en dessous ; vide pour la plus légère.
        Schema::table('event_categories', fn (Blueprint $table) => $table->unsignedSmallInteger('over_kg')->nullable());

        // La catégorie choisie par le club : elle ne change pas à la pesée.
        Schema::table('entries', fn (Blueprint $table) => $table->foreignUlid('entered_category_id')->nullable()->constrained('event_categories')->restrictOnDelete());

        // Le montant est copié : le président peut le changer ensuite sans toucher aux décisions prises.
        Schema::table('weigh_ins', function (Blueprint $table) {
            $table->unsignedInteger('fee_amount')->nullable();
            $table->timestamp('paid_at')->nullable();
        });

        DB::table('entries')->update(['entered_category_id' => DB::raw('event_category_id')]);

        foreach (DB::table('event_categories')->get() as $category) {
            $weight = DB::table('weight_categories')->find($category->weight_category_id);
            DB::table('event_categories')->where('id', $category->id)->update([
                'over_kg' => $category->is_over ? $category->limit_kg : DB::table('weight_categories')
                    ->where(['age_category_id' => $weight->age_category_id, 'sex' => $weight->sex, 'is_over' => false, 'active' => true])
                    ->where('limit_kg', '<', $category->limit_kg)->max('limit_kg'),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('weigh_ins', fn (Blueprint $table) => $table->dropColumn(['fee_amount', 'paid_at']));
        Schema::table('entries', fn (Blueprint $table) => $table->dropConstrainedForeignId('entered_category_id'));
        Schema::table('event_categories', fn (Blueprint $table) => $table->dropColumn('over_kg'));
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn('category_change_fee'));
    }
};
