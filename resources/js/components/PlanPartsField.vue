<script setup lang="ts">
import { computed, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useQuery } from '@tanstack/vue-query';
import { recipesApi } from '@/api/recipes';
import type { RecipeSummary } from '@/api/types';
import ChipGroup from '@/components/ui/ChipGroup.vue';
import FieldLabel from '@/components/ui/FieldLabel.vue';

/**
 * Chooses which ingredients of a dish are made at home with a recipe of
 * their own and not bought. The choice stays unknown, and with it up to
 * the server, until the recipes on offer are loaded. It then starts
 * with what the meal makes already, or for a dish new to the meal with
 * what the household usually makes.
 */
const recipeIds = defineModel<number[] | null>({ required: true });

const props = defineProps<{ recipe: RecipeSummary; current: number[] | null }>();

const { t } = useI18n();

const homemade = useQuery({
    queryKey: ['recipes', 'homemade', () => props.recipe.id],
    queryFn: () => recipesApi.homemade(props.recipe.id),
});

const options = computed(() =>
    (homemade.data.value ?? []).flatMap((option) =>
        option.recipes.map((recipe) => ({
            value: recipe.id,
            label: t('plan.parts.option', { product: option.product.name, recipe: recipe.title }),
        })),
    ),
);

const selected = computed({
    get: () => recipeIds.value ?? [],
    set: (ids: number[]) => {
        recipeIds.value = ids;
    },
});

watch(
    () => homemade.data.value,
    (loaded) => {
        if (loaded && recipeIds.value === null) {
            recipeIds.value =
                props.current ??
                loaded.flatMap((option) =>
                    option.chosen_recipe_id === null ? [] : [option.chosen_recipe_id],
                );
        }
    },
    { immediate: true },
);
</script>

<template>
    <div v-if="options.length > 0">
        <FieldLabel>{{ t('plan.parts.label') }}</FieldLabel>
        <ChipGroup v-model="selected" :options="options" />
        <p class="mt-2 text-sm text-ink-muted">{{ t('plan.parts.hint') }}</p>
    </div>
</template>
