<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useQuery } from '@tanstack/vue-query';
import { Ban, Check, PackageOpen } from 'lucide-vue-next';
import { pantryApi } from '@/api/planning';
import type { Ingredient } from '@/api/types';
import { useAmounts } from '@/composables/useAmounts';
import { setCookingUse, type IngredientUse } from '@/lib/cookingUse';
import { formatQuantity } from '@/lib/format';
import ActionRow from '@/components/ui/ActionRow.vue';
import AppButton from '@/components/ui/AppButton.vue';
import DialogPanel from '@/components/ui/DialogPanel.vue';
import NumberField from '@/components/ui/NumberField.vue';

/**
 * Says what was really used of an ingredient: what the recipe says, all
 * there is at home, nothing, or another quantity in the unit of the line.
 */
const open = defineModel<boolean>('open', { required: true });

const props = defineProps<{ mealId: number; ingredient: Ingredient; scale: number }>();

const { t, locale } = useI18n();
const { amount } = useAmounts();

const quantity = ref<number | null>(null);

const pantry = useQuery({ queryKey: ['pantry'], queryFn: pantryApi.list, enabled: open });

const stock = computed(() => {
    const product = props.ingredient.product;
    const lots = (pantry.data.value ?? []).filter((item) => item.product.id === product?.id);

    return product && lots.length > 0
        ? amount(
              lots.reduce((sum, item) => sum + item.amount, 0),
              product.base_unit,
          )
        : null;
});

function state(use: IngredientUse): void {
    setCookingUse(props.mealId, props.ingredient.id, use);
    open.value = false;
}
</script>

<template>
    <DialogPanel v-model:open="open" :title="ingredient.product?.name ?? ''" :close-label="t('common.close')">
        <div class="space-y-2">
            <ActionRow @click="state({ kind: 'recipe' })">
                <template #icon><Check class="size-5" /></template>
                {{ t('cooking.asRecipe') }}
                <span class="text-ink-muted">{{ formatQuantity(ingredient, scale, locale) }}</span>
            </ActionRow>
            <ActionRow @click="state({ kind: 'all' })">
                <template #icon><PackageOpen class="size-5" /></template>
                {{ t('cooking.allThereIs') }}
                <span v-if="stock" class="text-ink-muted">{{ stock }}</span>
            </ActionRow>
            <ActionRow @click="state({ kind: 'none' })">
                <template #icon><Ban class="size-5" /></template>
                {{ t('cooking.notUsed') }}
            </ActionRow>
        </div>
        <form
            v-if="ingredient.quantity !== null"
            class="flex items-end gap-2"
            @submit.prevent="quantity !== null && state({ kind: 'amount', quantity })"
        >
            <NumberField v-model="quantity" class="flex-1" :label="t('cooking.otherAmount')" :step="0.1" />
            <span v-if="ingredient.unit" class="pb-2.5 text-sm text-ink-muted">{{
                ingredient.unit.code
            }}</span>
            <AppButton type="submit" :disabled="quantity === null">{{ t('cooking.apply') }}</AppButton>
        </form>
    </DialogPanel>
</template>
