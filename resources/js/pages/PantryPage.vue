<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query';
import { Plus, Trash2 } from 'lucide-vue-next';
import { pantryApi } from '@/api/planning';
import type { PantryItem, Product } from '@/api/types';
import { useAmounts } from '@/composables/useAmounts';
import { useToasts } from '@/composables/useToasts';
import { daysUntil, toIsoDate } from '@/lib/dates';
import { formatDay } from '@/lib/format';
import PantryExpiredPanel from '@/components/PantryExpiredPanel.vue';
import PantryRestsPanel from '@/components/PantryRestsPanel.vue';
import PantryStaplesPanel from '@/components/PantryStaplesPanel.vue';
import ProductPicker from '@/components/ProductPicker.vue';
import AppButton from '@/components/ui/AppButton.vue';
import DateField from '@/components/ui/DateField.vue';
import DialogPanel from '@/components/ui/DialogPanel.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import NumberField from '@/components/ui/NumberField.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import SegmentedField from '@/components/ui/SegmentedField.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';

/**
 * What is at home: stock whose day has passed is asked about first, then
 * leftovers with dishes that use them, all other stock by expiry, and the
 * staples that are counted roughly.
 */
const SOON_DAYS = 2;

const { t, locale } = useI18n();
const { stock } = useAmounts();
const { showError } = useToasts();
const queryClient = useQueryClient();

const items = useQuery({ queryKey: ['pantry'], queryFn: pantryApi.list });

const expired = computed(() =>
    (items.data.value ?? []).filter((item) => item.expires_on !== null && daysUntil(item.expires_on) < 0),
);
const kept = computed(() => (items.data.value ?? []).filter((item) => !expired.value.includes(item)));

const isAdding = ref(false);
const product = ref<Product | null>(null);
const quantity = ref<number | null>(null);
const measure = ref<'base' | 'pieces'>('base');

const canCountPieces = computed(() => product.value !== null && product.value.base_unit !== 'piece');
const inPieces = computed(() => canCountPieces.value && measure.value === 'pieces');
const measureOptions = computed(() => [
    { value: 'base' as const, label: t(`baseUnits.${product.value?.base_unit ?? 'g'}`) },
    { value: 'pieces' as const, label: t('baseUnits.piece') },
]);
const amountUnit = computed(() =>
    product.value ? t(`baseUnits.${inPieces.value ? 'piece' : product.value.base_unit}`) : '',
);
const openedOn = ref<string | null>(toIsoDate(new Date()));

function refresh(): void {
    queryClient.invalidateQueries({ queryKey: ['pantry'] });
}

function expiryTone(item: PantryItem): 'danger' | 'warning' | 'neutral' {
    const days = daysUntil(item.expires_on ?? '');

    return days < 0 ? 'danger' : days <= SOON_DAYS ? 'warning' : 'neutral';
}

const add = useMutation({
    mutationFn: () =>
        pantryApi.create({
            product_id: product.value?.id ?? 0,
            amount: quantity.value ?? 0,
            in_pieces: inPieces.value,
            opened_on: openedOn.value,
        }),
    onSuccess: () => {
        refresh();
        isAdding.value = false;
        product.value = null;
        quantity.value = null;
        measure.value = 'base';
    },
    onError: showError,
});

const remove = useMutation({
    mutationFn: (id: number) => pantryApi.remove(id),
    onSuccess: refresh,
    onError: showError,
});
</script>

<template>
    <PageHeader :title="t('nav.pantry')" :subtitle="t('pantry.subtitle')">
        <AppButton variant="primary" @click="isAdding = true"
            ><Plus class="size-4" />{{ t('pantry.add') }}</AppButton
        >
    </PageHeader>

    <PantryExpiredPanel :items="expired" />
    <PantryRestsPanel />

    <ul v-if="kept.length" class="divide-y divide-line rounded-card border border-line bg-surface">
        <li v-for="item in kept" :key="item.id" class="flex items-center gap-3 px-4 py-3">
            <div class="min-w-0 flex-1">
                <p class="truncate font-medium">{{ item.product.name }}</p>
                <p class="text-sm text-ink-muted">{{ stock(item) }}</p>
            </div>
            <StatusBadge v-if="item.expires_on" :tone="expiryTone(item)">
                {{ t('pantry.expires', { date: formatDay(item.expires_on, locale) }) }}
            </StatusBadge>
            <AppButton
                size="icon"
                variant="ghost"
                :aria-label="t('common.delete')"
                @click="remove.mutate(item.id)"
            >
                <Trash2 class="size-4" />
            </AppButton>
        </li>
    </ul>
    <EmptyState
        v-else-if="!items.isPending.value && expired.length === 0"
        :title="t('pantry.empty')"
        :hint="t('pantry.emptyHint')"
    />
    <PantryStaplesPanel />

    <DialogPanel v-model:open="isAdding" :title="t('pantry.add')" :close-label="t('common.close')">
        <ProductPicker v-model="product" :label="t('products.product')" creatable />
        <NumberField
            v-model="quantity"
            :label="t('pantry.amount', { unit: amountUnit })"
            :step="inPieces ? 1 : 10"
        />
        <SegmentedField
            v-if="canCountPieces"
            v-model="measure"
            :label="t('pantry.countedIn')"
            :options="measureOptions"
        />
        <DateField v-model="openedOn" :label="t('pantry.openedOn')" />
        <template #actions>
            <AppButton
                variant="primary"
                :disabled="product === null || !quantity || add.isPending.value"
                @click="add.mutate()"
            >
                {{ t('common.save') }}
            </AppButton>
        </template>
    </DialogPanel>
</template>
