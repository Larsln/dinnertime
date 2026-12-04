<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { useMutation, useQueryClient } from '@tanstack/vue-query';
import { pantryApi } from '@/api/planning';
import type { PantryItem } from '@/api/types';
import { useAmounts } from '@/composables/useAmounts';
import { useToasts } from '@/composables/useToasts';
import { addDays, toIsoDate } from '@/lib/dates';
import { formatDay } from '@/lib/format';
import AppButton from '@/components/ui/AppButton.vue';

/**
 * Asks about stock whose day has passed instead of dropping it: either
 * it is gone, or it is still good and is asked about again in a few days.
 */
const STILL_GOOD_DAYS = 2;

defineProps<{ items: PantryItem[] }>();

const { t, locale } = useI18n();
const { amount } = useAmounts();
const { showError } = useToasts();
const queryClient = useQueryClient();

const settle = useMutation({
    mutationFn: async ({ item, isGone }: { item: PantryItem; isGone: boolean }) => {
        if (isGone) {
            await pantryApi.remove(item.id);
        } else {
            await pantryApi.update(item.id, { expires_on: toIsoDate(addDays(new Date(), STILL_GOOD_DAYS)) });
        }
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['pantry'] }),
    onError: showError,
});
</script>

<template>
    <section v-if="items.length" class="mb-6 rounded-card border border-line bg-danger-soft p-4">
        <h2 class="font-display text-lg font-bold text-ink">
            {{ t('pantry.expired.title', items.length) }}
        </h2>
        <p class="text-sm text-ink-muted">{{ t('pantry.expired.hint') }}</p>
        <ul class="mt-3 divide-y divide-line rounded-tile border border-line bg-surface">
            <li v-for="item in items" :key="item.id" class="flex flex-wrap items-center gap-3 px-3 py-2.5">
                <div class="min-w-0 flex-1">
                    <p class="truncate font-medium">{{ item.product.name }}</p>
                    <p class="text-sm text-ink-muted">
                        {{ amount(item.amount, item.product.base_unit) }}
                        <template v-if="item.expires_on">
                            · {{ t('pantry.expires', { date: formatDay(item.expires_on, locale) }) }}
                        </template>
                    </p>
                </div>
                <AppButton
                    size="sm"
                    :disabled="settle.isPending.value"
                    @click="settle.mutate({ item, isGone: false })"
                >
                    {{ t('pantry.expired.stillGood') }}
                </AppButton>
                <AppButton
                    size="sm"
                    variant="danger"
                    :disabled="settle.isPending.value"
                    @click="settle.mutate({ item, isGone: true })"
                >
                    {{ t('pantry.expired.gone') }}
                </AppButton>
            </li>
        </ul>
    </section>
</template>
