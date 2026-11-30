<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * How much to buy of a position added by hand, as the household
     * wrote it down: "3", "500 g" or "2 packs".
     */
    public function up(): void
    {
        Schema::table('shopping_list_items', function (Blueprint $table) {
            $table->string('quantity', 50)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shopping_list_items', fn (Blueprint $table) => $table->dropColumn('quantity'));
    }
};
