<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('pantry_items', function (Blueprint $table) {
            $table->foreignId('shopping_list_item_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::table('meal_plan_entries', function (Blueprint $table) {
            $table->json('consumed')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('meal_plan_entries', function (Blueprint $table) {
            $table->dropColumn('consumed');
        });

        Schema::table('pantry_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shopping_list_item_id');
        });
    }
};
