<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PantryStapleController extends Controller
{
    /**
     * List the staples: the products that are counted roughly, each with
     * how much there is of it. Those that call for a purchase come first.
     */
    public function __invoke(): AnonymousResourceCollection
    {
        $staples = Product::query()
            ->with('storeSection')
            ->where('is_pantry_staple', true)
            ->where('status', ReviewStatus::Confirmed)
            ->orderByRaw("stock_level = 'there'")
            ->orderBy('name')
            ->get();

        return ProductResource::collection($staples);
    }
}
