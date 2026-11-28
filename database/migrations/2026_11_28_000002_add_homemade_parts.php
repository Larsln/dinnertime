<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Recipes that exist yield no product and nothing is made at home, so
     * every ingredient is bought as before.
     */
    public function up(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->foreignId('yields_product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->decimal('yields_quantity', 10, 3)->nullable();
            $table->foreignId('yields_unit_id')->nullable()->constrained('units')->nullOnDelete();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('homemade_recipe_id')->nullable()->constrained('recipes')->nullOnDelete();
        });

        Schema::table('meal_plan_entries', function (Blueprint $table) {
            $table->foreignId('makes_product_id')->nullable()->constrained('products')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('meal_plan_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('makes_product_id');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('homemade_recipe_id');
        });

        Schema::table('recipes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('yields_unit_id');
            $table->dropColumn('yields_quantity');
            $table->dropConstrainedForeignId('yields_product_id');
        });
    }
};
