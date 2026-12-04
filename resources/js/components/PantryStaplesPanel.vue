<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { useQuery } from '@tanstack/vue-query';
import { pantryApi } from '@/api/planning';
import { useStockLevel } from '@/composables/useStockLevel';
import SegmentedField from '@/components/ui/SegmentedField.vue';

/**
 * The staples, which are counted roughly: each is there, runs low or is
 * out. What is not there is put on the shopping list by the server.
 */
const { t } = useI18n();
const { levels, setLevel } = useStockLevel();

const staples = useQuery({ queryKey: ['pantry', 'staples'], queryFn: pantryApi.staples });
</script>

<template>
    <section v-if="staples.data.value?.length" class="mt-8">
        <h2 class="font-display text-lg font-bold text-ink">{{ t('pantry.staples.title') }}</h2>
        <p class="mb-2 text-sm text-ink-muted">{{ t('pantry.staples.hint') }}</p>
        <ul class="divide-y divide-line rounded-card border border-line bg-surface">
            <li
                v-for="product in staples.data.value"
                :key="product.id"
                class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 px-4 py-2.5"
            >
                <span class="font-medium">{{ product.name }}</span>
                <SegmentedField
                    :model-value="product.stock_level"
                    :label="t('pantry.staples.levelOf', { name: product.name })"
                    :options="levels"
                    @update:model-value="setLevel.mutate({ product, level: $event })"
                />
            </li>
        </ul>
    </section>
</template>
