<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { productsApi } from '@/api/products';
import type { Product } from '@/api/types';
import { splitQuantity } from '@/lib/shoppingQuantity';
import ComboboxField from '@/components/ui/ComboboxField.vue';
import ProductIcon from '@/components/ProductIcon.vue';

/**
 * Adds a position to the shopping list: a product found while typing, or
 * the typed text itself for anything that is not a product. With
 * `quantities` a number in front, as in "3 Äpfel" or "500 g Mehl", says
 * how much to buy and is left out of the search.
 */
const props = withDefaults(defineProps<{ quantities?: boolean }>(), { quantities: false });

const emit = defineEmits<{
    product: [product: Product, quantity: string | null];
    text: [label: string, quantity: string | null];
}>();

const { t } = useI18n();

const SUGGESTIONS = 6;
const additions = ref(0);
const typed = ref('');

function split(text: string): { quantity: string | null; label: string } {
    return props.quantities ? splitQuantity(text) : { quantity: null, label: text };
}

const picked = computed<Product | null>({
    get: () => null,
    set: (product) => {
        if (product) {
            emit('product', product, split(typed.value).quantity);
            additions.value++;
        }
    },
});

async function search(term: string): Promise<Product[]> {
    typed.value = term;

    return (await productsApi.list({ search: split(term).label })).data.slice(0, SUGGESTIONS);
}

function addText(text: string): void {
    const { quantity, label } = split(text);

    emit('text', label, quantity);
    additions.value++;
}
</script>

<template>
    <ComboboxField
        :key="additions"
        v-model="picked"
        :search="search"
        :display="(product) => product.name"
        :label="t('shopping.add')"
        :placeholder="t('shopping.addPlaceholder')"
        pill
        :create-label="(name) => t('shopping.addText', { name })"
        @create="addText"
    >
        <template #item="{ item }">
            <span class="flex items-center gap-2">
                <ProductIcon
                    :icon="item.icon"
                    :section-key="item.store_section?.key"
                    class="size-5 text-ink-muted"
                />
                {{ item.name }}
            </span>
        </template>
    </ComboboxField>
</template>
