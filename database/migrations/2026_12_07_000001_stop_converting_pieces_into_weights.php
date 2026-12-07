<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Pieces no longer convert into a weight or a volume, in either
     * direction, so the amounts stored for them turn into the note that the
     * unit cannot be converted.
     */
    public function up(): void
    {
        $pieces = DB::table('units')->where('key', 'piece')->pluck('id');
        $measures = DB::table('units')->whereIn('kind', ['mass', 'volume'])->pluck('id');
        $locked = ['amount_in_base' => null, 'status' => 'confirmed', 'source' => 'rule', 'updated_at' => now()];

        DB::table('product_conversions')
            ->whereIn('unit_id', $pieces)
            ->whereIn('product_id', DB::table('products')->whereIn('base_unit', ['g', 'ml'])->select('id'))
            ->update($locked);

        DB::table('product_conversions')
            ->whereIn('unit_id', $measures)
            ->whereIn('product_id', DB::table('products')->where('base_unit', 'piece')->select('id'))
            ->update($locked);
    }

    /**
     * The amounts that were stored before are gone.
     */
    public function down(): void {}
};
