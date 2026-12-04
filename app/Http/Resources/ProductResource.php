<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'plural_name' => $this->plural_name,
            'icon' => $this->icon,
            'base_unit' => $this->base_unit,
            'is_pantry_staple' => $this->is_pantry_staple,
            'shelf_life_opened_days' => $this->shelf_life_opened_days,
            'shelf_life_days' => $this->shelf_life_days,
            'stock_level' => $this->stock_level,
            'note' => $this->note,
            'buy_as_id' => $this->buy_as_id,
            'buy_as' => $this->whenLoaded('buyAs', fn () => $this->buyAs === null ? null : ['id' => $this->buyAs->id, 'name' => $this->buyAs->name]),
            'generic_id' => $this->generic_id,
            'generic' => $this->whenLoaded('generic', fn () => $this->generic === null ? null : ['id' => $this->generic->id, 'name' => $this->generic->name]),
            'status' => $this->status,
            'enriched_at' => $this->enriched_at,
            'recipe_count' => $this->whenCounted('ingredients'),
            'store_section' => new StoreSectionResource($this->whenLoaded('storeSection')),
            'aliases' => $this->whenLoaded('aliases', fn () => $this->aliases->pluck('name')),
            'conversions' => ProductConversionResource::collection($this->whenLoaded('conversions')),
            'offers' => ProductOfferResource::collection($this->whenLoaded('offers')),
        ];
    }
}
