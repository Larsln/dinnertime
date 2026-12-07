import { reactive } from 'vue';
import type { Ingredient } from '@/api/types';

/**
 * What was done with an ingredient line while cooking: used as the recipe
 * says, left out, used up with all there is at home, or another quantity
 * in the unit of the line. Where the line was served from stock counted
 * in another measure, it says how much of that stock is left instead.
 */
export type IngredientUse =
    | { kind: 'recipe' }
    | { kind: 'none' }
    | { kind: 'all' }
    | { kind: 'amount'; quantity: number }
    | { kind: 'left'; quantity: number; inPieces: boolean };

/**
 * One line of the `used` list the server takes when a meal is cooked.
 */
export interface UsedLine {
    ingredient_id: number;
    quantity?: number;
    all?: boolean;
    left?: number;
    left_in_pieces?: boolean;
}

const STORAGE_KEY = 'dinnertime.cooking';

const meals = reactive(new Map<number, Map<number, IngredientUse>>(restore()));

function restore(): [number, Map<number, IngredientUse>][] {
    try {
        const stored = JSON.parse(sessionStorage.getItem(STORAGE_KEY) ?? '[]') as [
            number,
            [number, IngredientUse][],
        ][];

        return stored.map(([mealId, uses]) => [mealId, new Map(uses)]);
    } catch {
        return [];
    }
}

function persist(): void {
    try {
        sessionStorage.setItem(
            STORAGE_KEY,
            JSON.stringify([...meals].map(([mealId, uses]) => [mealId, [...uses]])),
        );
    } catch {
        return;
    }
}

/**
 * The lines checked off for a meal so far, kept while the browser tab
 * lives, so that they survive switching between the dish and its sides.
 */
export function cookingUses(mealId: number): Map<number, IngredientUse> {
    if (!meals.has(mealId)) {
        meals.set(mealId, new Map());
    }

    return meals.get(mealId) as Map<number, IngredientUse>;
}

/**
 * Check a line off with what was done with it, or uncheck it with `null`.
 */
export function setCookingUse(mealId: number, ingredientId: number, use: IngredientUse | null): void {
    const uses = cookingUses(mealId);

    if (use === null) {
        uses.delete(ingredientId);
    } else {
        uses.set(ingredientId, use);
    }

    persist();
}

/**
 * Forget what was checked off for a meal, once it is cooked.
 */
export function clearCookingUses(mealId: number): void {
    meals.delete(mealId);
    persist();
}

/**
 * What the server is told about the lines of a meal: nothing for a line
 * used as the recipe says, since that is what it books anyway. Lines that
 * were never checked off count as left out when `skipped` names them.
 */
export function usedLines(
    lines: Ingredient[],
    uses: Map<number, IngredientUse>,
    skipped: Set<number>,
): UsedLine[] {
    const used: UsedLine[] = [];

    for (const line of lines) {
        const use = uses.get(line.id) ?? (skipped.has(line.id) ? { kind: 'none' as const } : null);

        if (use?.kind === 'none') {
            used.push({ ingredient_id: line.id, quantity: 0 });
        } else if (use?.kind === 'all') {
            used.push({ ingredient_id: line.id, all: true });
        } else if (use?.kind === 'amount') {
            used.push({ ingredient_id: line.id, quantity: use.quantity });
        } else if (use?.kind === 'left') {
            used.push({ ingredient_id: line.id, left: use.quantity, left_in_pieces: use.inPieces });
        }
    }

    return used;
}
