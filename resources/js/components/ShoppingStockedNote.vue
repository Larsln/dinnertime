<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useMutation, useQueryClient } from '@tanstack/vue-query';
import { shoppingApi } from '@/api/planning';
import type { StockedNeed } from '@/api/types';
import { useAmounts } from '@/composables/useAmounts';
import { useToasts } from '@/composables/useToasts';
import AppButton from '@/components/ui/AppButton.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';

/**
 * What the meals need that the list counts on being at home. Whoever
 * shops looks it over, and a product that is not there after all is put
 * on the list with one confirmation.
 */
const props = defineProps<{ listId: number; needs: StockedNeed[] }>();

const { t } = useI18n();
const { amount } = useAmounts();
const { showError, showSuccess } = useToasts();
const queryClient = useQueryClient();

const missing = ref<StockedNeed | null>(null);

const report = useMutation({
    mutationFn: (need: StockedNeed) => shoppingApi.reportMissing(props.listId, need.product_id),
    onSuccess: (_, need) => {
        queryClient.invalidateQueries({ queryKey: ['shopping-list'] });
        queryClient.invalidateQueries({ queryKey: ['pantry'] });
        showSuccess(t('shopping.missingAdded', { name: need.name }));
    },
    onError: showError,
});

function label(need: StockedNeed): string {
    return need.needed_amount === null
        ? need.name
        : `${need.name} ${amount(need.needed_amount, need.base_unit)}`;
}
</script>

<template>
    <section class="mb-6">
        <h2 class="text-sm font-semibold text-ink-muted">{{ t('shopping.inStock') }}</h2>
        <p class="mb-2 text-sm text-ink-muted">{{ t('shopping.inStockHint') }}</p>
        <ul class="flex flex-wrap gap-2">
            <li v-for="need in needs" :key="need.product_id">
                <AppButton size="sm" :disabled="report.isPending.value" @click="missing = need">
                    {{ label(need) }}
                </AppButton>
            </li>
        </ul>
        <ConfirmDialog
            :open="missing !== null"
            :title="t('shopping.missingTitle', { name: missing?.name ?? '' })"
            :description="t('shopping.missingDescription')"
            :confirm-label="t('shopping.missingConfirm')"
            :cancel-label="t('common.cancel')"
            @update:open="missing = $event ? missing : null"
            @confirm="missing && report.mutate(missing)"
        />
    </section>
</template>
