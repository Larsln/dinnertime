<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { MessageCircleQuestion } from 'lucide-vue-next';
import type { MealPlanEntry } from '@/api/types';
import MealNotCookedDialog from '@/components/MealNotCookedDialog.vue';
import MealRateDialog from '@/components/MealRateDialog.vue';
import AppButton from '@/components/ui/AppButton.vue';

/**
 * Asks how one of today's meals was: rate it, or say that it was not
 * cooked today.
 */
defineProps<{ entry: MealPlanEntry }>();

const { t } = useI18n();

const isRating = ref(false);
const isSettling = ref(false);
</script>

<template>
    <section
        class="flex flex-wrap items-center gap-x-6 gap-y-4 rounded-card border border-line bg-accent-soft p-5"
    >
        <span
            class="hidden size-12 shrink-0 items-center justify-center rounded-full bg-surface text-accent sm:flex"
        >
            <MessageCircleQuestion class="size-6" />
        </span>
        <div class="min-w-48 flex-1">
            <p class="text-xs font-bold tracking-wider text-accent-deep uppercase">
                {{ t(`meals.${entry.meal}`) }}
            </p>
            <h2 class="font-display text-2xl font-bold tracking-tight text-ink">
                {{ t('mealCheck.question', { title: entry.recipe.title }) }}
            </h2>
        </div>
        <div class="flex flex-wrap gap-2">
            <AppButton variant="primary" @click="isRating = true">{{ t('mealCheck.rate') }}</AppButton>
            <AppButton @click="isSettling = true">{{ t('mealCheck.notCooked') }}</AppButton>
        </div>
        <MealRateDialog v-model:open="isRating" :entry="entry" />
        <MealNotCookedDialog v-model:open="isSettling" :entry="entry" />
    </section>
</template>
