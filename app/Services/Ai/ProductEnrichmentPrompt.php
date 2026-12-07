<?php

namespace App\Services\Ai;

use App\Enums\BaseUnit;
use App\Models\Product;
use App\Models\StoreSection;
use App\Models\Unit;
use App\Support\ProductIcons;
use Illuminate\Support\Collection;

/**
 * Prompt and response schema for suggesting the purchase details of a product.
 */
final readonly class ProductEnrichmentPrompt
{
    /**
     * @param  Collection<int, Unit>  $units  Units that need a conversion for the product.
     */
    public function __construct(
        private Product $product,
        private Collection $units,
    ) {}

    public function text(): string
    {
        $language = config('app.content_locale');
        $units = $this->units->map(self::unitLabel(...))->implode(', ');

        $lines = [
            'You maintain the grocery catalog of a private household.',
            "The household writes in the language with the code \"{$language}\" and shops in supermarkets where that language is spoken.",
            "Product: \"{$this->product->name}\"",
            '',
            'State typical values for this product:',
            '- icon: the key from the following list that pictures exactly this product, or its usual form in a shop. Use null when no key fits; never pick a merely similar product. Keys: '.implode(', ', ProductIcons::keys()).'.',
            '- store_section: the supermarket section where it is found.',
            '- base_unit: "g" for products bought by weight, "ml" for liquids bought by volume, "piece" for products bought by count such as eggs or lemons.',
            '- is_pantry_staple: true only for basics every household has in stock and never writes on a shopping list, such as salt, pepper, cooking oil or the water used for cooking.',
            '- shelf_life_opened_days: number of days the product stays good after it was opened or cut, stored correctly. Use null if it keeps for months.',
            '- shelf_life_days: number of days the product typically stays good unopened from the day it is bought, stored correctly, such as 3 for fresh minced meat or 7 for cream. Use null if it keeps for months.',
        ];

        if ($units !== '') {
            $lines[] = "- conversions: for each of these units, the amount of the product in the base unit that one unit corresponds to: {$units}. Give a typical value wherever the unit can sensibly measure the product, such as the weight of one milliliter or of one level tablespoon. Use null only where the unit makes no sense for the product or the amount varies too much to name one.";
        }

        return implode("\n", $lines);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(): array
    {
        $properties = [
            'icon' => ['type' => 'STRING', 'nullable' => true],
            'store_section' => ['type' => 'STRING', 'enum' => StoreSection::whereNotNull('key')->orderBy('position')->pluck('key')->all()],
            'base_unit' => ['type' => 'STRING', 'enum' => array_column(BaseUnit::cases(), 'value')],
            'is_pantry_staple' => ['type' => 'BOOLEAN'],
            'shelf_life_opened_days' => ['type' => 'INTEGER', 'nullable' => true],
            'shelf_life_days' => ['type' => 'INTEGER', 'nullable' => true],
        ];

        if ($this->units->isNotEmpty()) {
            $properties['conversions'] = [
                'type' => 'ARRAY',
                'items' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'unit' => ['type' => 'STRING', 'enum' => $this->units->map(self::unitLabel(...))->all()],
                        'amount' => ['type' => 'NUMBER', 'nullable' => true],
                    ],
                    'required' => ['unit', 'amount'],
                ],
            ];
        }

        return ['type' => 'OBJECT', 'properties' => $properties, 'required' => array_keys($properties)];
    }

    /**
     * Name a unit is referred to in the prompt and in the answer.
     */
    public static function unitLabel(Unit $unit): string
    {
        return $unit->key ?? $unit->displayCode();
    }
}
