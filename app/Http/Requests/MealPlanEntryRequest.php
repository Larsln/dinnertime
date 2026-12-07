<?php

namespace App\Http\Requests;

use App\Enums\MealType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates a plan entry. All fields are required when creating an entry
 * and optional when changing one. Who eats is given either as a number of
 * servings or as the members who eat plus a number of guests. The
 * recipes that make ingredients at home replace the household's usual
 * choice when they are given.
 */
class MealPlanEntryRequest extends FormRequest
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
            'date' => [$presence, 'date_format:Y-m-d'],
            'meal' => [$presence, Rule::enum(MealType::class)],
            'recipe_id' => [$presence, 'integer', 'exists:recipes,id'],
            'servings' => ['sometimes', 'integer', 'between:1,50'],
            'cooked' => ['sometimes', 'boolean'],
            'used' => ['sometimes', 'array', 'max:200'],
            'used.*.ingredient_id' => ['required', 'integer'],
            'used.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'used.*.all' => ['sometimes', 'boolean'],
            'used.*.left' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:1000000'],
            'used.*.left_in_pieces' => ['sometimes', 'boolean'],
            'eater_ids' => ['sometimes', 'array', 'max:50'],
            'eater_ids.*' => ['integer', 'distinct', 'exists:users,id'],
            'homemade_recipe_ids' => ['sometimes', 'array', 'max:20'],
            'homemade_recipe_ids.*' => ['integer', 'distinct', 'exists:recipes,id'],
            'guests' => ['sometimes', 'integer', 'between:0,50', Rule::when($this->input('eater_ids') === [], 'min:1')],
        ];
    }

    /**
     * Recipes that make ingredients of the meal at home, when the
     * request names them.
     *
     * @return list<int>|null
     */
    public function homemadeRecipeIds(): ?array
    {
        return $this->has('homemade_recipe_ids') ? array_map(intval(...), $this->validated('homemade_recipe_ids')) : null;
    }

    /**
     * Members who eat, when the request names them.
     *
     * @return list<int>|null
     */
    public function eaterIds(): ?array
    {
        return $this->has('eater_ids') ? array_map(intval(...), $this->validated('eater_ids')) : null;
    }

    /**
     * What the household really used of ingredient lines, when the
     * request says so: a quantity in the unit of the line, or `true` for
     * all there is at home. Lines without either are left to the recipe.
     * Where the stock is counted in another measure than the line, the
     * household says what is left of that stock instead.
     *
     * @return array<int, float|true|array{left: float, in_pieces: bool}>|null
     */
    public function used(): ?array
    {
        if (! $this->has('used')) {
            return null;
        }

        $used = [];

        foreach ($this->validated('used') as $line) {
            if (isset($line['left'])) {
                $used[(int) $line['ingredient_id']] = ['left' => (float) $line['left'], 'in_pieces' => (bool) ($line['left_in_pieces'] ?? false)];
            } elseif ($line['all'] ?? false) {
                $used[(int) $line['ingredient_id']] = true;
            } elseif (isset($line['quantity'])) {
                $used[(int) $line['ingredient_id']] = (float) $line['quantity'];
            }
        }

        return $used;
    }
}
