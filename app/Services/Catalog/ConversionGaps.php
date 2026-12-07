<?php

namespace App\Services\Catalog;

use App\Jobs\EnrichProduct;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Finds units a product states no conversion for yet.
 */
class ConversionGaps
{
    public function __construct(private readonly FixedConversions $fixed) {}

    /**
     * Units without a stored conversion that the product's ingredient
     * lines use or that every product states one for. Pieces are left
     * out: they are settled by rule and never asked for.
     *
     * @return Collection<int, Unit>
     */
    public function candidates(Product $product): Collection
    {
        $unitIds = RecipeIngredient::where('product_id', $product->id)->whereNotNull('unit_id')->distinct()->pluck('unit_id');

        return Unit::query()
            ->where(fn (Builder $query) => $query
                ->whereIn('id', $unitIds)
                ->orWhereIn('key', FixedConversions::CORE_KEYS))
            ->where(fn (Builder $query) => $query->whereNull('key')->orWhere('key', '!=', Unit::PIECE_KEY))
            ->whereNotIn('id', $product->conversions()->pluck('unit_id'))
            ->orderBy('id')
            ->get();
    }

    /**
     * Candidates that need a value for the product as it is: units its
     * base unit does not measure itself and that no rule settles.
     *
     * @return Collection<int, Unit>
     */
    public function unitsWithoutConversion(Product $product): Collection
    {
        return $this->candidates($product)
            ->reject(fn (Unit $unit) => $product->base_unit->isMeasuredBy($unit) || $this->fixed->isLocked($product, $unit))
            ->values();
    }

    /**
     * Whether the product was never enriched or still lacks a conversion.
     */
    public function needsEnrichment(Product $product): bool
    {
        return $product->enriched_at === null || $this->unitsWithoutConversion($product)->isNotEmpty();
    }

    /**
     * Queue AI suggestions for the products of a recipe that were never
     * enriched or lack a conversion.
     */
    public function enrichProductsOf(Recipe $recipe): void
    {
        Product::whereIn('id', $recipe->ingredients()->whereNotNull('product_id')->pluck('product_id'))
            ->get()
            ->filter($this->needsEnrichment(...))
            ->each(fn (Product $product) => EnrichProduct::dispatch($product));
    }
}
