<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useQuery } from '@tanstack/vue-query';
import { CalendarDays, TriangleAlert } from 'lucide-vue-next';
import { mealPlanApi } from '@/api/planning';
import type { MealPlanEntry } from '@/api/types';
import { currentLocale } from '@/i18n';
import { addDays, fromIsoDate, toIsoDate } from '@/lib/dates';
import AppButton from '@/components/ui/AppButton.vue';
import DateField from '@/components/ui/DateField.vue';

/**
 * Picks the day a single meal moves to. Ingredients that no longer keep
 * until that day are named as a hint; the meal can be moved all the same.
 */
const props = defineProps<{ entry: MealPlanEntry; disabled: boolean }>();

const emit = defineEmits<{ move: [date: string] }>();

const { t } = useI18n();

const date = ref<string | null>(toIsoDate(addDays(fromIsoDate(props.entry.date), 1)));

const isLater = computed(() => date.value !== null && date.value > props.entry.date);

const spoilage = useQuery({
    queryKey: ['meal-plan', 'spoilage', props.entry.id, date],
    queryFn: () => mealPlanApi.spoilage(props.entry.id, date.value ?? props.entry.date),
    enabled: isLater,
});

const spoiled = computed(() => (isLater.value ? (spoilage.data.value ?? []) : []));

function day(isoDate: string): string {
    return fromIsoDate(isoDate).toLocaleDateString(currentLocale(), {
        weekday: 'short',
        day: 'numeric',
        month: 'numeric',
    });
}
</script>

<template>
    <div class="space-y-2">
        <DateField v-model="date" :label="t('mealCheck.moveTo')" />
        <div
            v-if="spoiled.length > 0"
            class="rounded-field border border-line bg-warn-soft p-3 text-sm text-warn-deep"
            role="alert"
        >
            <p class="flex items-center gap-2 font-semibold">
                <TriangleAlert class="size-4 shrink-0" />{{ t('mealCheck.spoils') }}
            </p>
            <ul class="mt-1 list-disc pl-6">
                <li v-for="product in spoiled" :key="product.product_id">
                    {{ t('mealCheck.keepsUntil', { name: product.name, day: day(product.expires_on) }) }}
                </li>
            </ul>
        </div>
        <AppButton
            class="w-full"
            :disabled="disabled || !isLater || spoilage.isFetching.value"
            @click="date && emit('move', date)"
        >
            <CalendarDays class="size-4" />
            {{ t(spoiled.length > 0 ? 'mealCheck.moveAnyway' : 'mealCheck.move') }}
        </AppButton>
        <p class="text-sm text-ink-muted">{{ t('mealCheck.moveHint') }}</p>
    </div>
</template>
