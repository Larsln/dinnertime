<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { useQuery } from '@tanstack/vue-query';
import { mealPlanApi } from '@/api/planning';
import { useAmounts } from '@/composables/useAmounts';
import FieldLabel from '@/components/ui/FieldLabel.vue';
import SwitchField from '@/components/ui/SwitchField.vue';

/**
 * Asks which rests of opened packages a meal used up. A rest stays in the
 * pantry unless it is switched to used up; without rests nothing shows.
 */
const usedUp = defineModel<number[]>({ required: true });

const props = defineProps<{ entryId: number }>();

const { t } = useI18n();
const { amount } = useAmounts();

const rests = useQuery({
    queryKey: ['meal-plan', 'rests', props.entryId],
    queryFn: () => mealPlanApi.rests(props.entryId),
});

function toggle(productId: number, isUsedUp: boolean): void {
    usedUp.value = isUsedUp ? [...usedUp.value, productId] : usedUp.value.filter((id) => id !== productId);
}
</script>

<template>
    <div v-if="rests.data.value?.length">
        <FieldLabel>{{ t('mealCheck.rests') }}</FieldLabel>
        <SwitchField
            v-for="rest in rests.data.value"
            :key="rest.product_id"
            :model-value="usedUp.includes(rest.product_id)"
            :label="`${rest.name} · ${amount(rest.amount, rest.base_unit)}`"
            :hint="t(usedUp.includes(rest.product_id) ? 'mealCheck.restUsedUp' : 'mealCheck.restKept')"
            @update:model-value="toggle(rest.product_id, $event)"
        />
    </div>
</template>
