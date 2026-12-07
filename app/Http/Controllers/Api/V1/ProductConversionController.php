<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ReviewStatus;
use App\Enums\ValueSource;
use App\Http\Controllers\Controller;
use App\Http\Resources\ProductConversionResource;
use App\Models\Product;
use App\Models\Unit;
use App\Services\Catalog\FixedConversions;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ProductConversionController extends Controller
{
    /**
     * Set how much of the product one unit corresponds to, or state with a
     * missing amount that the unit cannot be converted. Values entered by a
     * user count as confirmed. Units a rule settles for the product take
     * no amount.
     */
    public function update(Request $request, Product $product, Unit $unit, FixedConversions $fixed): ProductConversionResource
    {
        $data = $request->validate([
            'amount_in_base' => ['present', 'nullable', 'numeric', 'gt:0', ...($fixed->isLocked($product, $unit) ? ['prohibited'] : [])],
        ]);

        $conversion = $product->conversions()->updateOrCreate(['unit_id' => $unit->id], [
            'amount_in_base' => $data['amount_in_base'],
            'status' => ReviewStatus::Confirmed,
            'source' => ValueSource::User,
        ]);

        return new ProductConversionResource($conversion->load('unit'));
    }

    /**
     * Remove the conversion for a unit. Units a rule settles stay recorded
     * as not convertible.
     */
    public function destroy(Product $product, Unit $unit, FixedConversions $fixed): Response
    {
        $product->conversions()->where('unit_id', $unit->id)->delete();
        $fixed->settle($product);

        return response()->noContent();
    }
}
