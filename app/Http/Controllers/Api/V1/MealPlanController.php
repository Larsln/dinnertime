<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\MealType;
use App\Http\Controllers\Controller;
use App\Http\Requests\MealPlanEntryRequest;
use App\Http\Requests\PeriodRequest;
use App\Http\Requests\SuggestMealPlanRequest;
use App\Http\Resources\MealPlanEntryResource;
use App\Http\Resources\SlotAssignmentResource;
use App\Models\MealPlanEntry;
use App\Models\Recipe;
use App\Services\Homemade\HomemadeParts;
use App\Services\HouseholdSettings;
use App\Services\Planning\MealPlanGenerator;
use App\Services\Planning\PantryConsumer;
use App\Services\Planning\ShoppingListRefresher;
use App\Services\Portions\PortionPlanner;
use App\Services\Sides\MealSides;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MealPlanController extends Controller
{
    private const array NOT_FILLED = ['cooked', 'eater_ids', 'guests', 'homemade_recipe_ids'];

    /**
     * List the entries of a period.
     */
    public function index(PeriodRequest $request): AnonymousResourceCollection
    {
        $entries = MealPlanEntry::query()
            ->with(['recipe.tags', 'feedback'])
            ->whereBetween('date', [$request->from(), $request->to()])
            ->orderBy('date')
            ->orderBy('id')
            ->get();

        return MealPlanEntryResource::collection($entries);
    }

    public function __construct(private readonly HomemadeParts $parts) {}

    /**
     * Schedule a recipe. What the household makes at home for it is
     * planned with it. Shopping lists covering the day follow.
     */
    public function store(MealPlanEntryRequest $request, HouseholdSettings $settings, ShoppingListRefresher $lists, PortionPlanner $portions): MealPlanEntryResource
    {
        $entry = new MealPlanEntry([
            'servings' => $settings->defaultServings(),
            ...$request->safe()->except(self::NOT_FILLED),
        ]);

        $portions->compose($entry, $request->eaterIds(), $request->integer('guests'));

        DB::transaction(function () use ($entry, $request) {
            $entry->save();
            $this->makeParts($entry, $request->homemadeRecipeIds(), true);
        });

        $lists->afterChangesOn([$entry->date]);

        return new MealPlanEntryResource($entry->load(['recipe.tags', 'feedback']));
    }

    /**
     * Change, move or swap an entry or mark it as cooked. Its sides and
     * parts follow, and one of them that is moved becomes a meal of its
     * own.
     * Shopping lists covering the old or the new day follow.
     */
    public function update(MealPlanEntryRequest $request, MealPlanEntry $entry, ShoppingListRefresher $lists, PortionPlanner $portions, MealSides $sides, PantryConsumer $consumer): MealPlanEntryResource
    {
        $previousDate = $entry->date;
        $entry->fill($request->safe()->except(self::NOT_FILLED));

        if ($request->has('eater_ids')) {
            $portions->compose($entry, $request->eaterIds(), $request->integer('guests'));
        } elseif ($entry->isDirty('servings')) {
            $portions->compose($entry, null);
        } elseif ($entry->isDirty('recipe_id')) {
            $portions->refresh($entry);
        }

        if ($request->has('cooked')) {
            $entry->cooked_at = $request->boolean('cooked') ? ($entry->cooked_at ?? now()) : null;
        }

        if ($entry->isDirty(['date', 'meal'])) {
            $entry->fill(['parent_id' => null, 'makes_product_id' => null]);
        }

        $changesShopping = $request->has('homemade_recipe_ids') || $entry->isDirty(['date', 'recipe_id', 'servings', 'portions', 'eaters', 'guests', 'cooked_at']);
        $changesDish = $entry->parent_id === null && $entry->isDirty('recipe_id');
        $sides->follow($entry);
        $this->parts->follow($entry);

        DB::transaction(function () use ($entry, $request, $changesDish) {
            $entry->save();
            $this->makeParts($entry, $request->homemadeRecipeIds(), $changesDish);
        });

        if ($entry->cooked_at !== null && $request->filled('used_up_product_ids')) {
            $consumer->useUp($entry, array_map(intval(...), $request->validated('used_up_product_ids')));
        }

        if ($changesShopping) {
            $lists->afterChangesOn([$previousDate, $entry->date]);
        }

        return new MealPlanEntryResource($entry->load(['recipe.tags', 'feedback']));
    }

    /**
     * Make at home what the request names for a meal, or what the
     * household usually makes when the request leaves it open and the
     * dish is new to the meal.
     *
     * @param  list<int>|null  $recipeIds
     */
    private function makeParts(MealPlanEntry $entry, ?array $recipeIds, bool $isNewDish): void
    {
        if ($entry->parent_id !== null) {
            return;
        }

        if ($recipeIds !== null) {
            $this->parts->choose($entry, $recipeIds);
        } elseif ($isNewDish) {
            $this->parts->makeRemembered($entry);
        }
    }

    /**
     * Remove an entry. Removing a part buys its product again, from now
     * on. Shopping lists covering the day follow.
     */
    public function destroy(MealPlanEntry $entry, ShoppingListRefresher $lists): Response
    {
        $entry->makes_product_id === null ? $entry->delete() : $this->parts->buy($entry);
        $lists->afterChangesOn([$entry->date]);

        return response()->noContent();
    }

    /**
     * Suggest recipes for chosen days and meals without saving them.
     * Clients show the suggestion, let the user lock or re-roll single
     * meals and save what is accepted with the batch endpoint.
     */
    public function suggest(SuggestMealPlanRequest $request, MealPlanGenerator $generator): AnonymousResourceCollection
    {
        $suggestion = $generator->suggest($request->toPlanRequest());

        return SlotAssignmentResource::collection($suggestion->assignments)
            ->additional(['meta' => ['candidate_count' => $suggestion->candidateCount]]);
    }

    /**
     * Schedule several recipes at once, each with the sides named for it.
     * Shopping lists covering the days follow.
     */
    public function storeBatch(Request $request, ShoppingListRefresher $lists, PortionPlanner $portions, MealSides $sides): JsonResponse
    {
        $data = $request->validate([
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.date' => ['required', 'date_format:Y-m-d'],
            'entries.*.meal' => ['required', Rule::enum(MealType::class)],
            'entries.*.recipe_id' => ['required', 'integer', 'exists:recipes,id'],
            'entries.*.servings' => ['required', 'integer', 'between:1,50'],
            'entries.*.side_recipe_ids' => ['sometimes', 'array'],
            'entries.*.side_recipe_ids.*' => ['integer', 'exists:recipes,id'],
        ]);

        $entries = DB::transaction(fn () => array_map(
            function (array $attributes) use ($portions, $sides) {
                $entry = new MealPlanEntry(Arr::except($attributes, 'side_recipe_ids'));
                $portions->compose($entry, null);
                $entry->save();
                $this->parts->makeRemembered($entry);
                Recipe::findMany($attributes['side_recipe_ids'] ?? [])->each(fn (Recipe $side) => $sides->attach($entry, $side));

                return $entry->load(['recipe.tags', 'feedback']);
            },
            $data['entries'],
        ));

        $lists->afterChangesOn(array_map(fn (MealPlanEntry $entry) => $entry->date, $entries));

        return MealPlanEntryResource::collection($entries)->response()->setStatusCode(201);
    }
}
