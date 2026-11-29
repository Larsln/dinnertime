<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The time of day a member is asked how the meal was, and what a
     * bought position gave back to the pantry for meals that were
     * skipped.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('meal_check_time', 5)->nullable();
        });

        Schema::table('shopping_list_items', function (Blueprint $table) {
            $table->json('stocked_amounts')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shopping_list_items', fn (Blueprint $table) => $table->dropColumn('stocked_amounts'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('meal_check_time'));
    }
};
