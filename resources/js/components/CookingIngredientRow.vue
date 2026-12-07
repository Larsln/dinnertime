<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { SlidersHorizontal } from 'lucide-vue-next';
import type { Ingredient } from '@/api/types';
import { cookingUses, setCookingUse } from '@/lib/cookingUse';
import { useAmounts } from '@/composables/useAmounts';
import { formatQuantity } from '@/lib/format';
import CookingUseDialog from '@/components/CookingUseDialog.vue';
import AppButton from '@/components/ui/AppButton.vue';
import CheckboxField from '@/components/ui/CheckboxField.vue';

/**
 * An ingredient line of a meal that is being cooked. Checking it off says
 * it was used as the recipe says; the button behind it says otherwise.
 */
const props = defineProps<{ mealId: number; ingredient: Ingredient; scale: number; remark: string }>();

const { t, locale } = useI18n();
const { amount } = useAmounts();

const isStating = ref(false);

const use = computed(() => cookingUses(props.mealId).get(props.ingredient.id) ?? null);

const isChecked = computed({
    get: () => use.value !== null,
    set: (checked: boolean) =>
        setCookingUse(props.mealId, props.ingredient.id, checked ? { kind: 'recipe' } : null),
});

const name = computed(() => props.ingredient.product?.name ?? props.ingredient.raw_text ?? '');

const stated = computed(() => {
    if (use.value?.kind === 'none') {
        return t('cooking.notUsed');
    }

    if (use.value?.kind === 'all') {
        return t('cooking.allThereIs');
    }

    if (use.value?.kind === 'amount') {
        return formatQuantity({ ...props.ingredient, quantity: use.value.quantity }, 1, locale.value);
    }

    if (use.value?.kind === 'left') {
        const unit = use.value.inPieces ? 'piece' : (props.ingredient.product?.base_unit ?? 'g');

        return t('cooking.leftStated', { amount: amount(use.value.quantity, unit) });
    }

    return null;
});
</script>

<template>
    <li class="flex items-center gap-3 py-1.5">
        <CheckboxField v-model="isChecked" :aria-label="t('cooking.used', { name })" />
        <span
            class="w-16 shrink-0 text-right font-semibold tabular-nums"
            :class="{ 'text-ink-muted line-through': stated !== null }"
        >
            {{ formatQuantity(ingredient, scale, locale) }}
        </span>
        <span class="min-w-0 flex-1" :class="{ 'text-ink-muted line-through': use?.kind === 'none' }">
            {{ name }}
            <span class="text-ink-muted">{{ remark }}</span>
            <span v-if="stated" class="block text-xs font-semibold text-accent-deep no-underline">
                {{ stated }}
            </span>
        </span>
        <AppButton
            v-if="ingredient.product"
            variant="ghost"
            size="icon"
            :aria-label="t('cooking.state', { name })"
            @click="isStating = true"
        >
            <SlidersHorizontal class="size-4" />
        </AppButton>
        <CookingUseDialog
            v-if="ingredient.product"
            v-model:open="isStating"
            :meal-id="mealId"
            :ingredient="ingredient"
            :scale="scale"
        />
    </li>
</template>
