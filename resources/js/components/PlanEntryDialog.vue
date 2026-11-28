<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useMutation, useQueryClient } from '@tanstack/vue-query';
import { mealPlanApi } from '@/api/planning';
import type { MealPlanEntry, MealType, RecipeSummary } from '@/api/types';
import { useHouseholdSettings } from '@/composables/useHouseholdSettings';
import { useToasts } from '@/composables/useToasts';
import { MEAL_TYPES } from '@/lib/meals';
import PlanEatersField from '@/components/PlanEatersField.vue';
import PlanPartsField from '@/components/PlanPartsField.vue';
import PlanSidesField from '@/components/PlanSidesField.vue';
import RecipePicker from '@/components/RecipePicker.vue';
import AppButton from '@/components/ui/AppButton.vue';
import DateField from '@/components/ui/DateField.vue';
import DialogPanel from '@/components/ui/DialogPanel.vue';
import SelectField from '@/components/ui/SelectField.vue';

/**
 * Schedules a recipe for a meal, or changes a planned one: another
 * recipe, another day or meal, other people who eat, other sides. A
 * dish that names the kinds of side it is served with offers them,
 * and one with ingredients that can be made at home offers that.
 * Recipe and day can be preset by the place the dialog is opened from.
 */
const open = defineModel<boolean>('open', { required: true });

const props = withDefaults(
    defineProps<{
        date: string;
        recipe?: RecipeSummary | null;
        entry?: MealPlanEntry | null;
        sides?: MealPlanEntry[];
        parts?: MealPlanEntry[];
    }>(),
    { recipe: null, entry: null, sides: () => [], parts: () => [] },
);

const { t } = useI18n();
const { showError, showSuccess } = useToasts();
const queryClient = useQueryClient();
const { defaultServings, members } = useHouseholdSettings();

const selectedRecipe = ref<RecipeSummary | null>(null);
const selectedDate = ref<string | null>(null);
const meal = ref<MealType | null>('dinner');
const eaterIds = ref<number[]>([]);
const guests = ref<number | null>(0);
const sideIds = ref<number[]>([]);
const partIds = ref<number[] | null>(null);
const keepsDish = ref(false);

const headCount = computed(() => eaterIds.value.length + (guests.value ?? 0));

const mealOptions = computed(() => MEAL_TYPES.map((value) => ({ value, label: t(`meals.${value}`) })));

watch(open, (isOpen) => {
    if (isOpen) {
        selectedRecipe.value = props.entry?.recipe ?? props.recipe;
        selectedDate.value = props.entry?.date ?? props.date;
        meal.value = props.entry?.meal ?? 'dinner';
        sideIds.value = props.sides.map((side) => side.recipe.id);
        partIds.value = null;
        keepsDish.value = props.entry !== null;
        seat();
    }
});

/**
 * Seat those who eat the planned meal, or for a new one the household
 * filled up with guests to its usual number of servings.
 */
function seat(): void {
    eaterIds.value = props.entry
        ? (props.entry.eaters ?? []).map((eater) => eater.user_id)
        : members.value.map((member) => member.id);
    guests.value = props.entry
        ? props.entry.eaters === null
            ? props.entry.servings
            : props.entry.guests
        : Math.max(0, defaultServings.value - members.value.length);
}

watch([members, defaultServings], () => {
    if (open.value && !props.entry) {
        seat();
    }
});

/**
 * Take the sides that were deselected off the meal and serve the newly
 * chosen ones. A side the server dropped already is gone either way.
 */
function saveSides(mealId: number): Promise<unknown> {
    const dropped = props.sides.filter((side) => !sideIds.value.includes(side.recipe.id));
    const added = sideIds.value.filter((id) => !props.sides.some((side) => side.recipe.id === id));

    return Promise.all([
        ...dropped.map((side) => mealPlanApi.remove(side.id).catch(() => undefined)),
        ...added.map((id) => mealPlanApi.addSide(mealId, id)),
    ]);
}

/**
 * Another dish starts without sides and with what the household usually
 * makes at home for it.
 */
function onDishChanged(): void {
    sideIds.value = [];
    partIds.value = null;
    keepsDish.value = false;
}

const save = useMutation({
    mutationFn: async () => {
        const values = {
            date: selectedDate.value ?? props.date,
            meal: meal.value ?? 'dinner',
            recipe_id: selectedRecipe.value?.id ?? 0,
            eater_ids: eaterIds.value,
            guests: guests.value ?? 0,
            ...(partIds.value === null ? {} : { homemade_recipe_ids: partIds.value }),
        };

        const saved = await (props.entry
            ? mealPlanApi.update(props.entry.id, values)
            : mealPlanApi.create(values));

        await saveSides(saved.id);
    },
    onSuccess: () => {
        queryClient.invalidateQueries({ queryKey: ['meal-plan'] });
        queryClient.invalidateQueries({ queryKey: ['shopping-list'] });
        showSuccess(t(props.entry ? 'plan.changed' : 'plan.added'));
        open.value = false;
    },
    onError: showError,
});
</script>

<template>
    <DialogPanel
        v-model:open="open"
        :title="t(entry ? 'plan.editEntry' : 'plan.addEntry')"
        :close-label="t('common.close')"
    >
        <RecipePicker
            v-if="!recipe"
            v-model="selectedRecipe"
            :label="t('plan.recipe')"
            @update:model-value="onDishChanged"
        />
        <DateField v-model="selectedDate" :label="t('plan.date')" />
        <SelectField v-model="meal" :options="mealOptions" :label="t('plan.meal')" />
        <PlanEatersField v-model:eater-ids="eaterIds" v-model:guests="guests" :members="members" />
        <PlanSidesField
            v-if="selectedRecipe && selectedRecipe.side_options.length > 0"
            v-model="sideIds"
            :recipe="selectedRecipe"
        />
        <PlanPartsField
            v-if="selectedRecipe"
            :key="selectedRecipe.id"
            v-model="partIds"
            :recipe="selectedRecipe"
            :current="keepsDish ? parts.map((part) => part.recipe.id) : null"
        />
        <template #actions>
            <AppButton
                variant="primary"
                :disabled="selectedRecipe === null || headCount < 1 || save.isPending.value"
                @click="save.mutate()"
            >
                {{ t('common.save') }}
            </AppButton>
        </template>
    </DialogPanel>
</template>
