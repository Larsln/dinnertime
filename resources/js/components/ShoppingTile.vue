<script setup lang="ts">
import { computed, ref, toRef } from 'vue';
import { Primitive } from 'reka-ui';
import { Ban, Check } from 'lucide-vue-next';
import type { ShoppingListItem } from '@/api/types';
import { useLongPress } from '@/composables/useLongPress';
import { useShoppingAmounts } from '@/composables/useShoppingAmounts';
import { useShoppingItem } from '@/composables/useShoppingItem';
import { useStores } from '@/composables/useStores';
import ProductIcon from '@/components/ProductIcon.vue';
import ShoppingItemDialog from '@/components/ShoppingItemDialog.vue';

/**
 * Tile of the shopping list: a line icon, the product's name and a short
 * amount. Products bought as this one follow by name, so whoever shops
 * sees the nuance and decides what to take. A tap checks the product off
 * or brings it back. A generic product asks which kind was taken first,
 * so its tap opens everything about the position, as a long press or a
 * right click does for any tile. A position added by hand shows how much
 * to buy as it was written down.
 */
const props = defineProps<{ item: ShoppingListItem }>();

const { short } = useShoppingAmounts();
const { isActive } = useStores();
const { isChecked, isSkipped, isSettled, asksKind, name, outcome, check, reopen } = useShoppingItem(
    toRef(props, 'item'),
);

const isOpen = ref(false);
const longPress = useLongPress(() => (isOpen.value = true));

const hasInfo = computed(
    () =>
        asksKind.value ||
        Boolean(props.item.product?.note) ||
        props.item.variants.length > 0 ||
        (props.item.product?.offers ?? []).some(isActive),
);
const baseUnit = computed(() => props.item.product?.base_unit ?? 'g');
const hasOwnAmounts = computed(
    () =>
        props.item.purchase_amount !== null ||
        props.item.needed_amount !== null ||
        props.item.extra_amounts.length > 0,
);

/**
 * The amount in as few characters as possible, for the tile: what was
 * written down for a position added by hand, else what the plan needs.
 * Without an amount of its own, the tile names its variants with theirs
 * instead.
 */
const shortAmount = computed(() => {
    if (props.item.is_manual && props.item.quantity) {
        return props.item.quantity;
    }

    return hasOwnAmounts.value
        ? short(props.item, baseUnit.value)
        : props.item.variants.map((variant) => short(variant, variant.base_unit)).join(' + ');
});

const summary = computed(() =>
    shortAmount.value ? `${props.item.is_approximate ? '≈ ' : ''}${shortAmount.value}` : null,
);

const variantNames = computed(() => props.item.variants.map((variant) => variant.name).join(', '));

/**
 * Settle the position with one tap where nothing has to be asked.
 */
function tap(): void {
    if (longPress.claim()) {
        return;
    }

    if (isSettled.value) {
        reopen.mutate();
    } else if (asksKind.value) {
        isOpen.value = true;
    } else {
        check.mutate(null);
    }
}
</script>

<template>
    <li>
        <Primitive
            as="button"
            type="button"
            :aria-pressed="isSettled"
            :aria-haspopup="asksKind ? 'dialog' : undefined"
            class="relative flex aspect-square w-full cursor-pointer touch-manipulation flex-col items-center justify-center gap-1 rounded-tile border p-1.5 text-center transition-colors select-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent"
            :class="
                isSettled
                    ? 'border-line bg-sunken text-done-ink hover:bg-line'
                    : 'border-transparent bg-accent text-on-accent hover:bg-accent-hover'
            "
            @click="tap"
            @contextmenu.prevent="isOpen = true"
            v-on="longPress.handlers"
        >
            <span
                v-if="hasInfo"
                class="absolute top-1.5 right-1.5 size-1.5 rounded-full bg-current opacity-80"
            />
            <Ban v-if="isSkipped" class="size-9 text-done-mark" aria-hidden="true" />
            <Check v-else-if="isChecked" class="size-9 text-done-mark" aria-hidden="true" />
            <ProductIcon
                v-else
                :icon="item.product?.icon"
                :section-key="item.product?.store_section?.key"
                class="size-9"
            />
            <span
                class="line-clamp-1 w-full text-xs leading-tight font-semibold"
                :class="{ 'line-through': isSettled }"
                >{{ name }}</span
            >
            <span v-if="outcome" class="w-full truncate text-[10px] leading-none font-medium">{{
                outcome
            }}</span>
            <span v-else-if="summary" class="w-full truncate text-[10px] leading-none font-medium">{{
                summary
            }}</span>
            <span
                v-if="variantNames && hasOwnAmounts"
                class="w-full truncate text-[10px] leading-none font-medium opacity-80"
                >+ {{ variantNames }}</span
            >
        </Primitive>
        <ShoppingItemDialog
            v-model:open="isOpen"
            :item="item"
            :summary="summary"
            :has-own-amounts="hasOwnAmounts"
        />
    </li>
</template>
