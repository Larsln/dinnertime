import { api, data } from './client';
import type { UsedLine } from '@/lib/cookingUse';
import type { SuggestBody, Suggestion } from '@/lib/planWizard';
import type {
    MealPlanEntry,
    MealType,
    PantryItem,
    PantryRests,
    PlanReason,
    PortionVerdict,
    Product,
    ShoppingList,
    ShoppingListItem,
    SpoiledProduct,
    StockAnswer,
} from './types';

export interface Period {
    from: string;
    to: string;
}

interface Servings {
    servings: number;
}

/**
 * Who eats a meal: the members who join and a number of guests.
 */
interface Eaters {
    eater_ids: number[];
    guests: number;
}

/**
 * Recipes that make ingredients of a meal at home. Left out, the
 * household's usual choice applies.
 */
interface Homemade {
    homemade_recipe_ids?: number[];
}

export const mealPlanApi = {
    list: (period: Period) => data(api.get<{ data: MealPlanEntry[] }>('/meal-plan', { ...period })),
    create: (entry: { date: string; meal: MealType; recipe_id: number } & (Servings | Eaters) & Homemade) =>
        data(api.post<{ data: MealPlanEntry }>('/meal-plan', entry)),
    update: (
        id: number,
        changes: {
            date?: string;
            meal?: MealType;
            recipe_id?: number;
            cooked?: boolean;
            used?: UsedLine[];
        } & Partial<Servings & Eaters> &
            Homemade,
    ) => data(api.patch<{ data: MealPlanEntry }>(`/meal-plan/${id}`, changes)),
    addSide: (id: number, recipeId: number) =>
        data(api.post<{ data: MealPlanEntry }>(`/meal-plan/${id}/sides`, { recipe_id: recipeId })),
    setPortionFeedback: (id: number, verdict: PortionVerdict | null) =>
        data(api.put<{ data: MealPlanEntry }>(`/meal-plan/${id}/portion-feedback`, { verdict })),
    remove: (id: number) => api.delete(`/meal-plan/${id}`),
    skip: (id: number) => api.post<void>(`/meal-plan/${id}/skip`),
    spoilage: (id: number, date: string) =>
        data(api.get<{ data: SpoiledProduct[] }>(`/meal-plan/${id}/spoilage`, { date })),
    shift: (from: string, days: number) =>
        data(api.post<{ data: MealPlanEntry[] }>('/meal-plan/shift', { from, days })),
    reasons: (period: Period) =>
        data(
            api.get<{ data: { entry_id: number; reasons: PlanReason[] }[] }>('/meal-plan/reasons', {
                ...period,
            }),
        ),
    suggest: (body: SuggestBody) =>
        api.post<{ data: Suggestion[]; meta: { candidate_count: number } }>('/meal-plan/suggest', body),
    saveBatch: (
        entries: {
            date: string;
            meal: MealType;
            recipe_id: number;
            servings: number;
            side_recipe_ids?: number[];
        }[],
    ) => data(api.post<{ data: MealPlanEntry[] }>('/meal-plan/batch', { entries })),
};

export const pantryApi = {
    list: () => data(api.get<{ data: PantryItem[] }>('/pantry')),
    rests: () => data(api.get<{ data: PantryRests }>('/pantry/rests')),
    create: (item: { product_id: number; amount: number; in_pieces?: boolean; opened_on?: string | null }) =>
        data(api.post<{ data: PantryItem }>('/pantry', item)),
    staples: () => data(api.get<{ data: Product[] }>('/pantry/staples')),
    update: (id: number, changes: { amount?: number; expires_on?: string | null }) =>
        data(api.patch<{ data: PantryItem }>(`/pantry/${id}`, changes)),
    remove: (id: number) => api.delete(`/pantry/${id}`),
};

export const shoppingApi = {
    current: () => data(api.get<{ data: ShoppingList }>('/shopping-lists/current')),
    sync: (period: Period) => data(api.post<{ data: ShoppingList }>('/shopping-lists', period)),
    answerStock: (id: number, productId: number, answer: StockAnswer | null) =>
        data(api.put<{ data: ShoppingList }>(`/shopping-lists/${id}/stock-answers/${productId}`, { answer })),
    reportMissing: (id: number, productId: number) =>
        data(api.post<{ data: ShoppingList }>(`/shopping-lists/${id}/missing`, { product_id: productId })),
    addItem: (
        listId: number,
        entry: ({ label: string } | { product_id: number }) & { quantity?: string | null },
    ) => data(api.post<{ data: ShoppingListItem }>(`/shopping-lists/${listId}/items`, entry)),
    setChecked: (itemId: number, checked: boolean, boughtProductId: number | null = null) =>
        data(
            api.patch<{ data: ShoppingListItem }>(`/shopping-list-items/${itemId}`, {
                checked,
                ...(boughtProductId === null ? {} : { bought_product_id: boughtProductId }),
            }),
        ),
    setQuantity: (itemId: number, quantity: string | null) =>
        data(api.patch<{ data: ShoppingListItem }>(`/shopping-list-items/${itemId}`, { quantity })),
    setSkipped: (itemId: number, skipped: boolean) =>
        data(api.patch<{ data: ShoppingListItem }>(`/shopping-list-items/${itemId}`, { skipped })),
    substitute: (
        itemId: number,
        substitute: { substitute_product_id: number } | { substitute_label: string },
    ) =>
        data(
            api.patch<{ data: ShoppingListItem }>(`/shopping-list-items/${itemId}`, {
                checked: true,
                ...substitute,
            }),
        ),
    removeItem: (itemId: number) => api.delete(`/shopping-list-items/${itemId}`),
};
