<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query';
import { ChefHat } from 'lucide-vue-next';
import { mealPlanApi } from '@/api/planning';
import { recipesApi } from '@/api/recipes';
import type { Ingredient } from '@/api/types';
import { useToasts } from '@/composables/useToasts';
import { clearCookingUses, cookingUses, usedLines } from '@/lib/cookingUse';
import MealRateDialog from '@/components/MealRateDialog.vue';
import AppButton from '@/components/ui/AppButton.vue';
import DialogPanel from '@/components/ui/DialogPanel.vue';
import SwitchField from '@/components/ui/SwitchField.vue';

/**
 * Ends cooking a planned meal: what was checked off leaves the pantry.
 * Lines of the dish, its sides and its parts that were not checked off
 * are asked about once, each used as the recipe says unless switched off.
 * Then the meal can be rated.
 */
const props = defineProps<{ mealId: number; date: string }>();

const { t } = useI18n();
const { showError } = useToasts();
const queryClient = useQueryClient();

const isAsking = ref(false);
const isRating = ref(false);
const skipped = ref(new Set<number>());

const period = computed(() => ({ from: props.date, to: props.date }));
const plan = useQuery({ queryKey: ['meal-plan', period], queryFn: () => mealPlanApi.list(period.value) });

const dish = computed(() => plan.data.value?.find((entry) => entry.id === props.mealId) ?? null);
const courses = computed(() =>
    (plan.data.value ?? []).filter((entry) => entry.id === props.mealId || entry.parent_id === props.mealId),
);

const recipes = useQuery({
    queryKey: ['recipe', 'courses', () => courses.value.map((entry) => entry.recipe.id)],
    queryFn: () => Promise.all(courses.value.map((entry) => recipesApi.get(entry.recipe.id))),
    enabled: () => courses.value.length > 0,
});

const lines = computed<Ingredient[]>(() =>
    (recipes.data.value ?? []).flatMap((recipe) => recipe.ingredients).filter((line) => line.product),
);
const open = computed(() => lines.value.filter((line) => !cookingUses(props.mealId).has(line.id)));

const cook = useMutation({
    mutationFn: () =>
        mealPlanApi.update(props.mealId, {
            cooked: true,
            used: usedLines(lines.value, cookingUses(props.mealId), skipped.value),
        }),
    onSuccess: () => {
        clearCookingUses(props.mealId);
        queryClient.invalidateQueries({ queryKey: ['meal-plan'] });
        queryClient.invalidateQueries({ queryKey: ['shopping-list'] });
        queryClient.invalidateQueries({ queryKey: ['pantry'] });
        isAsking.value = false;
        isRating.value = true;
    },
    onError: showError,
});

function finish(): void {
    skipped.value = new Set();

    if (open.value.length > 0) {
        isAsking.value = true;
    } else {
        cook.mutate();
    }
}

function setUsed(ingredientId: number, used: boolean): void {
    const next = new Set(skipped.value);

    if (used) {
        next.delete(ingredientId);
    } else {
        next.add(ingredientId);
    }

    skipped.value = next;
}
</script>

<template>
    <div v-if="dish && dish.cooked_at === null">
        <AppButton
            variant="primary"
            class="w-full"
            :disabled="!recipes.data.value || cook.isPending.value"
            @click="finish"
        >
            <ChefHat class="size-4" />{{ t('cooking.done') }}
        </AppButton>
        <p class="mt-1 text-sm text-ink-muted">{{ t('cooking.doneHint') }}</p>
        <DialogPanel
            v-model:open="isAsking"
            :title="t('cooking.openTitle')"
            :description="t('cooking.openHint')"
            :close-label="t('common.close')"
        >
            <SwitchField
                v-for="line in open"
                :key="line.id"
                :model-value="!skipped.has(line.id)"
                :label="line.product?.name ?? ''"
                :hint="t(skipped.has(line.id) ? 'cooking.notUsed' : 'cooking.asRecipe')"
                @update:model-value="setUsed(line.id, $event)"
            />
            <template #actions>
                <AppButton variant="primary" :disabled="cook.isPending.value" @click="cook.mutate()">
                    {{ t('cooking.book') }}
                </AppButton>
            </template>
        </DialogPanel>
        <MealRateDialog v-model:open="isRating" :entry="dish" />
    </div>
</template>
