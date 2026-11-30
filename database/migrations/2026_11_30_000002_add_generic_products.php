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
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('generic_id')->nullable()->constrained('products')->nullOnDelete();
        });

        Schema::table('shopping_list_items', function (Blueprint $table) {
            $table->foreignId('bought_product_id')->nullable()->constrained('products')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('shopping_list_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bought_product_id');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('generic_id');
        });
    }
};
