import type { MealPlanEntry } from '@/api/types';
import { MEAL_TYPES } from './meals';

/**
 * Time of day a member is asked at when they switch the question on.
 */
export const DEFAULT_CHECK_TIME = '20:00';

/**
 * Time of day of a moment, written `HH:MM` like the member's setting.
 */
export function clockOf(moment: Date): string {
    return `${String(moment.getHours()).padStart(2, '0')}:${String(moment.getMinutes()).padStart(2, '0')}`;
}

/**
 * Today's meals to ask about: those not cooked yet once the time the
 * member chose has come, in the order they are eaten. Sides and parts
 * belong to their meal, and without a chosen time nobody is asked.
 */
export function mealsToCheck(
    entries: MealPlanEntry[],
    today: string,
    clock: string,
    checkTime: string | null,
): MealPlanEntry[] {
    if (checkTime === null || clock < checkTime) {
        return [];
    }

    return entries
        .filter((entry) => entry.date === today && entry.parent_id === null && entry.cooked_at === null)
        .sort((a, b) => MEAL_TYPES.indexOf(a.meal) - MEAL_TYPES.indexOf(b.meal));
}
