<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { X } from 'lucide-vue-next';
import type { MealPlanEntry } from '@/api/types';
import { daysUntil } from '@/lib/dates';
import { formatNumber } from '@/lib/format';
import { cookingRoute } from '@/lib/planSides';
import PortionVerdictField from '@/components/PortionVerdictField.vue';
import AppButton from '@/components/ui/AppButton.vue';

/**
 * One side served with a planned meal: its recipe scaled to its own
 * portions, how the portion was once it was eaten, and a button to take
 * it off the meal. With `part` set it is an ingredient made at home
 * instead, which nobody rates, whose removal buys it again and which
 * tells how many times its recipe is made.
 */
const props = defineProps<{ side: MealPlanEntry; part?: boolean }>();

defineEmits<{ remove: [] }>();

const { t, locale } = useI18n();

const amount = computed(() =>
    props.part
        ? t('plan.parts.times', {
              count: formatNumber(props.side.portions / (props.side.recipe.servings ?? 1), locale.value),
          })
        : t('plan.servingsLong', { count: formatNumber(props.side.portions, locale.value) }),
);
const isEaten = computed(() => props.side.cooked_at !== null || daysUntil(props.side.date) <= 0);
</script>

<template>
    <li class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
        <span class="text-ink-muted">{{ t(part ? 'plan.parts.homemade' : 'plan.sides.with') }}</span>
        <RouterLink
            :to="cookingRoute(side)"
            class="font-medium text-ink hover:text-accent-deep"
            draggable="false"
        >
            {{ side.recipe.title }}
        </RouterLink>
        <span class="text-xs text-ink-muted">{{ amount }}</span>
        <AppButton
            size="icon"
            variant="ghost"
            class="size-6!"
            :aria-label="t(part ? 'plan.parts.buy' : 'plan.sides.remove', { name: side.recipe.title })"
            @click="$emit('remove')"
        >
            <X class="size-3.5" />
        </AppButton>
        <PortionVerdictField v-if="isEaten && !part" class="basis-full" :entry="side" />
    </li>
</template>
