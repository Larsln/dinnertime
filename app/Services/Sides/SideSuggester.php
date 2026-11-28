<?php

namespace App\Services\Sides;

use App\Models\Recipe;
use App\Models\User;
use App\Services\Planning\SlotAssignment;
use Random\Randomizer;

/**
 * Proposes a side for every suggested dish that is served with one.
 */
class SideSuggester
{
    public function __construct(
        private readonly MealSides $sides,
        private readonly Randomizer $randomizer,
    ) {}

    /**
     * The assignments, each dish that names kinds of sides with one of
     * them. The sides take turns, none is proposed again before the
     * others were.
     *
     * @param  list<SlotAssignment>  $assignments
     * @return list<SlotAssignment>
     */
    public function propose(array $assignments, User $user): array
    {
        $used = [];
        $options = [];

        return array_map(function (SlotAssignment $assignment) use (&$used, &$options, $user) {
            $dish = $assignment->recipe;
            $choices = $options[$dish->id] ??= $this->optionsFor($dish, $user);

            if ($choices === []) {
                return $assignment;
            }

            $shuffled = $this->randomizer->shuffleArray($choices);
            $side = array_find($shuffled, fn (Recipe $recipe) => ! isset($used[$recipe->id]));

            if ($side === null) {
                $used = [];
                $side = $shuffled[0];
            }

            $used[$side->id] = true;

            return $assignment->withSide($side);
        }, $assignments);
    }

    /**
     * @return list<Recipe>
     */
    private function optionsFor(Recipe $dish, User $user): array
    {
        if (($dish->side_options ?? []) === []) {
            return [];
        }

        return $this->sides->optionsFor($dish)->withMarksOf($user)->with('tags')->get()->all();
    }
}
