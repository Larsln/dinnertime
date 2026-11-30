<script setup lang="ts">
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useMutation, useQueryClient } from '@tanstack/vue-query';
import { shoppingApi } from '@/api/planning';
import type { ShoppingListItem } from '@/api/types';
import { useToasts } from '@/composables/useToasts';
import AppButton from '@/components/ui/AppButton.vue';
import DialogPanel from '@/components/ui/DialogPanel.vue';
import TextField from '@/components/ui/TextField.vue';

/**
 * Says how much to buy of a position added by hand, in the household's
 * own words. An empty field takes the amount off again.
 */
const open = defineModel<boolean>('open', { required: true });

const props = defineProps<{ item: ShoppingListItem; name: string }>();

const { t } = useI18n();
const { showError } = useToasts();
const queryClient = useQueryClient();

const quantity = ref('');

watch(open, (isOpen) => {
    if (isOpen) {
        quantity.value = props.item.quantity ?? '';
    }
});

const save = useMutation({
    mutationFn: () => shoppingApi.setQuantity(props.item.id, quantity.value.trim() || null),
    onSuccess: () => {
        queryClient.invalidateQueries({ queryKey: ['shopping-list'] });
        open.value = false;
    },
    onError: showError,
});
</script>

<template>
    <DialogPanel v-model:open="open" :title="name" :close-label="t('common.close')">
        <form id="shopping-quantity" @submit.prevent="save.mutate()">
            <TextField
                v-model="quantity"
                :label="t('shopping.quantity')"
                :placeholder="t('shopping.quantityPlaceholder')"
            />
        </form>
        <template #actions>
            <AppButton
                variant="primary"
                type="submit"
                form="shopping-quantity"
                :disabled="quantity.length > 50 || save.isPending.value"
            >
                {{ t('common.save') }}
            </AppButton>
        </template>
    </DialogPanel>
</template>
