<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Stock of a product sold by weight or volume can be counted in pieces
     * as well, and a list remembers whether stock in the other measure
     * covers what its meals need.
     */
    public function up(): void
    {
        Schema::table('pantry_items', function (Blueprint $table) {
            $table->boolean('in_pieces')->default(false);
        });

        Schema::table('shopping_lists', function (Blueprint $table) {
            $table->json('stock_answers')->nullable();
        });

        Schema::table('shopping_list_items', function (Blueprint $table) {
            $table->json('stock_question')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pantry_items', function (Blueprint $table) {
            $table->dropColumn('in_pieces');
        });

        Schema::table('shopping_lists', function (Blueprint $table) {
            $table->dropColumn('stock_answers');
        });

        Schema::table('shopping_list_items', function (Blueprint $table) {
            $table->dropColumn('stock_question');
        });
    }
};
