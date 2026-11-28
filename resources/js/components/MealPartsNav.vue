<script setup lang="ts">
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { useQuery } from '@tanstack/vue-query';
import { TabsRoot } from 'reka-ui';
import { mealPlanApi } from '@/api/planning';
import { cookingRoute, partsByMeal, sidesByMeal } from '@/lib/planSides';
import TabBar from '@/components/ui/TabBar.vue';
import TabItem from '@/components/ui/TabItem.vue';

/**
 * Switches between everything cooked for one planned meal: the dish, its
 * sides and the ingredients made at home for it, each opened with the
 * portions planned for it. Shows nothing for a meal that is one dish.
 */
const props = defineProps<{ mealId: number; date: string; recipeId: number }>();

const { t } = useI18n();
const router = useRouter();

const period = computed(() => ({ from: props.date, to: props.date }));
const plan = useQuery({
    queryKey: ['meal-plan', period],
    queryFn: () => mealPlanApi.list(period.value),
});

const courses = computed(() => {
    const entries = plan.data.value ?? [];
    const dish = entries.filter((entry) => entry.id === props.mealId);

    return [
        ...dish.map((entry) => ({ entry, note: null })),
        ...(sidesByMeal(entries).get(props.mealId) ?? []).map((entry) => ({
            entry,
            note: t('cooking.side'),
        })),
        ...(partsByMeal(entries).get(props.mealId) ?? []).map((entry) => ({
            entry,
            note: t('cooking.homemade'),
        })),
    ];
});

const current = computed({
    get: () => String(courses.value.find(({ entry }) => entry.recipe.id === props.recipeId)?.entry.id ?? ''),
    set: (id: string) => {
        const course = courses.value.find(({ entry }) => String(entry.id) === id);

        if (course) {
            router.replace(cookingRoute(course.entry));
        }
    },
});
</script>

<template>
    <nav v-if="courses.length > 1" :aria-label="t('cooking.title')">
        <p class="mb-1.5 text-xs font-bold tracking-wider text-ink-muted uppercase">
            {{ t('cooking.title') }}
        </p>
        <TabsRoot v-model="current">
            <TabBar class="inline-flex max-w-full flex-wrap rounded-card!">
                <TabItem v-for="{ entry, note } in courses" :key="entry.id" :value="String(entry.id)">
                    {{ entry.recipe.title }}
                    <span v-if="note" class="ml-1 text-xs font-normal text-ink-muted">{{ note }}</span>
                </TabItem>
            </TabBar>
        </TabsRoot>
    </nav>
</template>
