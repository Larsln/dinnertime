<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { Product } from '@/api/types';
import { useReferenceData } from '@/composables/useReferenceData';
import ProductPicker from '@/components/ProductPicker.vue';
import QuantityField from '@/components/QuantityField.vue';
import SelectField from '@/components/ui/SelectField.vue';

/**
 * The product a recipe makes and how much of it, for recipes whose
 * result other dishes use as an ingredient, such as tortillas. Meals
 * that need the product can then make it at home.
 */
const product = defineModel<Product | null>('product', { required: true });
const quantity = defineModel<number | null>('quantity', { required: true });
const unitId = defineModel<number | null>('unitId', { required: true });

const { t } = useI18n();
const { units } = useReferenceData();

const unitOptions = computed(() => units.value.map((unit) => ({ value: unit.id, label: unit.code })));
const unit = computed(() => units.value.find((entry) => entry.id === unitId.value) ?? null);
</script>

<template>
    <div class="space-y-3">
        <ProductPicker v-model="product" :label="t('recipes.yields.product')" creatable />
        <div v-if="product !== null" class="grid grid-cols-2 gap-3">
            <QuantityField v-model="quantity" :unit="unit" :placeholder="t('recipes.quantity')" />
            <SelectField
                v-model="unitId"
                :options="unitOptions"
                :placeholder="t('recipes.unit')"
                :empty-label="t('recipes.noUnit')"
            />
        </div>
        <p class="text-sm text-ink-muted">{{ t('recipes.yields.hint') }}</p>
    </div>
</template>
