<?php

namespace App\Http\Requests;

use App\Enums\BaseUnit;
use App\Models\PantryItem;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates a pantry item. Product and amount are required when creating
 * an item, everything is optional when changing one. Only stock of a
 * product sold by weight or volume can be counted in pieces instead.
 */
class PantryItemRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $presence = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'product_id' => [$presence, 'integer', 'exists:products,id'],
            'amount' => [$presence, 'numeric', 'gt:0'],
            'in_pieces' => ['sometimes', 'boolean', Rule::prohibitedIf(fn () => $this->boolean('in_pieces') && $this->product()?->base_unit === BaseUnit::Piece)],
            'opened_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'expires_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * Product the item is or will be stock of.
     */
    private function product(): ?Product
    {
        $item = $this->route('item');

        return Product::find($this->input('product_id')) ?? ($item instanceof PantryItem ? $item->product : null);
    }
}
