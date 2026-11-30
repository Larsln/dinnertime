<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { X } from 'lucide-vue-next';
import { productsApi } from '@/api/products';
import type { Product } from '@/api/types';
import AppButton from '@/components/ui/AppButton.vue';
import ComboboxField from '@/components/ui/ComboboxField.vue';

/**
 * Chooses the generic product another one is a kind of, such as onion
 * for red onion. Only products measured the same way that are no kind
 * themselves are offered, since this works one level deep.
 */
type Generic = Pick<Product, 'id' | 'name'>;

const model = defineModel<Generic | null>({ required: true });

const props = defineProps<{ product: Product }>();

const { t } = useI18n();

async function search(term: string): Promise<Generic[]> {
    return (await productsApi.list({ search: term })).data.filter(
        (candidate) =>
            candidate.id !== props.product.id &&
            candidate.generic_id === null &&
            candidate.base_unit === props.product.base_unit,
    );
}
</script>

<template>
    <div>
        <div class="flex items-end gap-2">
            <ComboboxField
                v-model="model"
                class="flex-1"
                :search="search"
                :display="(candidate) => candidate.name"
                :label="t('products.generic')"
                :placeholder="t('products.genericNone')"
                :empty-text="t('common.noResults')"
            />
            <AppButton
                v-if="model"
                size="icon"
                variant="ghost"
                :aria-label="t('products.genericClear')"
                @click="model = null"
            >
                <X class="size-4" />
            </AppButton>
        </div>
        <p class="mt-1 text-xs text-ink-muted">{{ t('products.genericHint') }}</p>
    </div>
</template>
