import { ref } from 'vue';
import type { MealPlanEntry } from '@/api/types';

/**
 * Dragging a planned meal onto another day of the week. A mouse drags
 * right away, a finger after a long press. The day the meal hovers over
 * is known while it does, and dropping it there hands meal and day to
 * `move`.
 */
export function usePlanDrag(move: (entry: MealPlanEntry, day: string) => void) {
    const dragged = ref<MealPlanEntry | null>(null);
    const target = ref<string | null>(null);

    function start(entry: MealPlanEntry, event: DragEvent): void {
        dragged.value = entry;

        if (event.dataTransfer) {
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', entry.recipe.title);
        }
    }

    /**
     * Offer a day as the place to drop, unless it is the day the meal
     * is on already.
     */
    function over(day: string, event: DragEvent): void {
        if (dragged.value !== null && dragged.value.date !== day) {
            event.preventDefault();
            target.value = day;
        }
    }

    /**
     * Forget a day once the meal left it, not while it passes over what
     * the day contains.
     */
    function leave(day: string, event: DragEvent): void {
        const section = event.currentTarget as HTMLElement;

        if (target.value === day && !section.contains(event.relatedTarget as Node | null)) {
            target.value = null;
        }
    }

    function drop(day: string): void {
        if (dragged.value !== null && dragged.value.date !== day) {
            move(dragged.value, day);
        }

        end();
    }

    function end(): void {
        dragged.value = null;
        target.value = null;
    }

    return { dragged, target, start, over, leave, drop, end };
}
