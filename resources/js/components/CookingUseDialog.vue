<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useQuery } from '@tanstack/vue-query';
import { Ban, Check, PackageMinus, PackageOpen, PackageX } from 'lucide-vue-next';
import { pantryApi } from '@/api/planning';
import type { Ingredient, StockLevel } from '@/api/types';
import { useAmounts } from '@/composables/useAmounts';
import { useStockLevel } from '@/composables/useStockLevel';
import { setCookingUse, type IngredientUse } from '@/lib/cookingUse';
import { formatQuantity } from '@/lib/format';
import ActionRow from '@/components/ui/ActionRow.vue';
import AppButton from '@/components/ui/AppButton.vue';
import DialogPanel from '@/components/ui/DialogPanel.vue';
import NumberField from '@/components/ui/NumberField.vue';

/**
 * Says what was really used of an ingredient: what the recipe says, all
 * there is at home, nothing, or another quantity in the unit of the line.
 * Pieces never convert into a weight, so where the recipe counts pieces
 * and the stock is weighed, or the other way round, one says how much of
 * that stock is left.
 * A staple is not counted by amount; of it one says that it runs low or
 * is out, which puts it on the shopping list.
 */
const open = defineModel<boolean>('open', { required: true });

const props = defineProps<{ mealId: number; ingredient: Ingredient; scale: number }>();

const { t, locale } = useI18n();
const { amount } = useAmounts();
const { setLevel } = useStockLevel();

const quantity = ref<number | null>(null);

const pantry = useQuery({ queryKey: ['pantry'], queryFn: pantryApi.list, enabled: open });

const lots = computed(() =>
    (pantry.data.value ?? []).filter((item) => item.product.id === props.ingredient.product?.id),
);

function total(inPieces: boolean): number {
    return lots.value
        .filter((item) => item.in_pieces === inPieces)
        .reduce((sum, item) => sum + item.amount, 0);
}

const stock = computed(() => {
    const product = props.ingredient.product;

    if (!product || lots.value.length === 0) {
        return null;
    }

    return [
        total(false) > 0 ? amount(total(false), product.base_unit) : null,
        total(true) > 0 ? amount(total(true), 'piece') : null,
    ]
        .filter(Boolean)
        .join(' + ');
});

/**
 * Stock in the measure the line does not count in: weighed stock for a
 * line in pieces, pieces for a line in a weight or volume.
 */
const otherStock = computed(() => {
    const product = props.ingredient.product;
    const unit = props.ingredient.unit;

    if (!product || product.base_unit === 'piece') {
        return null;
    }

    const countsPieces = unit === null || unit.key === 'piece';
    const isMeasured = unit?.kind === (product.base_unit === 'g' ? 'mass' : 'volume');
    const inPieces = !countsPieces;

    if ((!countsPieces && !isMeasured) || total(inPieces) <= 0) {
        return null;
    }

    return {
        inPieces,
        unit: t(`baseUnits.${inPieces ? 'piece' : product.base_unit}`),
        text: amount(total(inPieces), inPieces ? 'piece' : product.base_unit),
    };
});

const left = ref<number | null>(null);

const isStaple = computed(
    () =>
        props.ingredient.product?.is_pantry_staple === true &&
        props.ingredient.product.status === 'confirmed',
);

function report(level: StockLevel): void {
    if (props.ingredient.product) {
        setLevel.mutate({ product: props.ingredient.product, level });
    }

    setCookingUse(props.mealId, props.ingredient.id, { kind: 'recipe' });
    open.value = false;
}

function state(use: IngredientUse): void {
    setCookingUse(props.mealId, props.ingredient.id, use);
    open.value = false;
}
</script>

<template>
    <DialogPanel v-model:open="open" :title="ingredient.product?.name ?? ''" :close-label="t('common.close')">
        <div v-if="isStaple" class="space-y-2">
            <p class="text-sm text-ink-muted">{{ t('cooking.stapleHint') }}</p>
            <ActionRow @click="report('low')">
                <template #icon><PackageMinus class="size-5" /></template>
                {{ t('pantry.staples.low') }}
            </ActionRow>
            <ActionRow @click="report('out')">
                <template #icon><PackageX class="size-5" /></template>
                {{ t('pantry.staples.out') }}
            </ActionRow>
        </div>
        <div v-else class="space-y-2">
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
            v-if="!isStaple && ingredient.quantity !== null"
            class="flex items-end gap-2"
            @submit.prevent="quantity !== null && state({ kind: 'amount', quantity })"
        >
            <NumberField v-model="quantity" class="flex-1" :label="t('cooking.otherAmount')" :step="0.1" />
            <span v-if="ingredient.unit" class="pb-2.5 text-sm text-ink-muted">{{
                ingredient.unit.code
            }}</span>
            <AppButton type="submit" :disabled="quantity === null">{{ t('cooking.apply') }}</AppButton>
        </form>
        <form
            v-if="!isStaple && otherStock"
            class="flex items-end gap-2"
            @submit.prevent="
                left !== null && state({ kind: 'left', quantity: left, inPieces: otherStock.inPieces })
            "
        >
            <NumberField
                v-model="left"
                class="flex-1"
                :label="t('cooking.leftOf', { stock: otherStock.text })"
                :step="otherStock.inPieces ? 1 : 10"
            />
            <span class="pb-2.5 text-sm text-ink-muted">{{ otherStock.unit }}</span>
            <AppButton type="submit" :disabled="left === null">{{ t('cooking.apply') }}</AppButton>
        </form>
    </DialogPanel>
</template>
