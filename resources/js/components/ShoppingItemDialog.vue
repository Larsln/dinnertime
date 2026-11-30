<script setup lang="ts">
import { ref, toRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { Ban, Check, Repeat, Trash2, Undo2 } from 'lucide-vue-next';
import type { ShoppingListItem } from '@/api/types';
import { useShoppingItem } from '@/composables/useShoppingItem';
import ShoppingAddField from '@/components/ShoppingAddField.vue';
import ShoppingTileInfo from '@/components/ShoppingTileInfo.vue';
import ActionRow from '@/components/ui/ActionRow.vue';
import AppButton from '@/components/ui/AppButton.vue';
import DialogPanel from '@/components/ui/DialogPanel.vue';
import TextField from '@/components/ui/TextField.vue';

/**
 * Everything about one position of the shopping list in one place. An
 * open position is settled with one tap on a row: bought, for a generic
 * product with the kind that was taken, something else bought in its
 * place, or not bought at all. A settled one is opened again. A position
 * added by hand says how much to buy and can be deleted. Below that it
 * tells what exactly to buy, which recipes need it and what remains.
 */
const open = defineModel<boolean>('open', { required: true });

const props = defineProps<{ item: ShoppingListItem; summary: string | null; hasOwnAmounts: boolean }>();

const { t } = useI18n();
const { isSkipped, isSettled, asksKind, name, check, reopen, skip, substitute, setQuantity, remove } =
    useShoppingItem(toRef(props, 'item'), () => (open.value = false));

const isSubstituting = ref(false);
const quantity = ref('');

watch(open, (isOpen) => {
    if (isOpen) {
        isSubstituting.value = false;
        quantity.value = props.item.quantity ?? '';
    }
});
</script>

<template>
    <DialogPanel
        v-model:open="open"
        :title="name"
        :description="summary ?? undefined"
        :close-label="t('common.close')"
    >
        <template v-if="isSubstituting">
            <p class="text-sm text-ink-muted">{{ t('shopping.substituteDescription', { name }) }}</p>
            <ShoppingAddField
                @product="(product) => substitute.mutate({ substitute_product_id: product.id })"
                @text="(label) => substitute.mutate({ substitute_label: label })"
            />
            <AppButton variant="ghost" size="sm" @click="isSubstituting = false">
                {{ t('shopping.back') }}
            </AppButton>
        </template>
        <template v-else>
            <ActionRow v-if="isSettled" @click="reopen.mutate()">
                <template #icon><Undo2 class="size-5" /></template>
                {{ t(isSkipped ? 'shopping.unskip' : 'shopping.reopen') }}
            </ActionRow>
            <div v-else class="grid gap-1.5">
                <p v-if="asksKind" class="text-sm font-semibold text-ink">{{ t('shopping.whichKind') }}</p>
                <ActionRow
                    v-for="kind in asksKind ? item.choices : []"
                    :key="kind.product_id"
                    variant="primary"
                    @click="check.mutate(kind.product_id)"
                >
                    <template #icon><Check class="size-5" /></template>
                    {{ kind.name }}
                </ActionRow>
                <ActionRow :variant="asksKind ? 'plain' : 'primary'" @click="check.mutate(null)">
                    <template #icon><Check class="size-5" /></template>
                    {{ t(asksKind ? 'shopping.anyKind' : 'shopping.bought') }}
                </ActionRow>
                <ActionRow @click="isSubstituting = true">
                    <template #icon><Repeat class="size-5" /></template>
                    {{ t(asksKind ? 'shopping.somethingElse' : 'shopping.substitute') }}
                </ActionRow>
                <ActionRow v-if="!item.is_manual" @click="skip.mutate()">
                    <template #icon><Ban class="size-5" /></template>
                    {{ t('shopping.skip') }}
                </ActionRow>
            </div>
            <form
                v-if="item.is_manual && !isSettled"
                class="flex items-end gap-2"
                @submit.prevent="setQuantity.mutate(quantity.trim() || null)"
            >
                <TextField
                    v-model="quantity"
                    class="flex-1"
                    :label="t('shopping.quantity')"
                    :placeholder="t('shopping.quantityPlaceholder')"
                />
                <AppButton type="submit" :disabled="quantity.length > 50 || setQuantity.isPending.value">
                    {{ t('common.save') }}
                </AppButton>
            </form>
            <ActionRow v-if="item.is_manual" variant="danger" @click="remove.mutate()">
                <template #icon><Trash2 class="size-5" /></template>
                {{ t('common.delete') }}
            </ActionRow>
            <section v-if="item.product" class="border-t border-line pt-3 text-sm text-ink">
                <ShoppingTileInfo :item="item" :has-own-amounts="hasOwnAmounts" />
            </section>
        </template>
    </DialogPanel>
</template>
