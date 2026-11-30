import { computed, type Ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useMutation, useQueryClient } from '@tanstack/vue-query';
import { shoppingApi } from '@/api/planning';
import type { ShoppingListItem } from '@/api/types';
import { useToasts } from '@/composables/useToasts';

type Substitute = { substitute_product_id: number } | { substitute_label: string };

/**
 * State of a shopping list position and everything that can be done
 * about it: check it off, with the kind that was taken or with what was
 * bought in its place, skip it, open it again, say how much to buy of a
 * manual one, or delete that.
 */
export function useShoppingItem(item: Ref<ShoppingListItem>, onDone: () => void = () => undefined) {
    const { t } = useI18n();
    const { showError } = useToasts();
    const queryClient = useQueryClient();

    const isChecked = computed(() => item.value.checked_at !== null);
    const isSkipped = computed(() => item.value.skipped_at !== null);
    const isSettled = computed(() => isChecked.value || isSkipped.value);
    const asksKind = computed(() => !isSettled.value && item.value.choices.length > 0);
    const name = computed(() => item.value.product?.name ?? item.value.label ?? '');

    /**
     * What a settled position says below its name: that it is not bought,
     * what was bought in its place, or which kind was taken.
     */
    const outcome = computed(() => {
        if (isSkipped.value) {
            return t('shopping.skipped');
        }

        return item.value.substitute
            ? t('shopping.substituted', { name: item.value.substitute.name })
            : (item.value.bought?.name ?? null);
    });

    function change<Input = void>(request: (input: Input) => Promise<unknown>) {
        return useMutation({
            mutationFn: request,
            onSuccess: () => {
                queryClient.invalidateQueries({ queryKey: ['shopping-list'] });
                onDone();
            },
            onError: showError,
        });
    }

    const check = change((kindId: number | null) => shoppingApi.setChecked(item.value.id, true, kindId));
    const reopen = change(() =>
        isSkipped.value
            ? shoppingApi.setSkipped(item.value.id, false)
            : shoppingApi.setChecked(item.value.id, false),
    );
    const skip = change(() => shoppingApi.setSkipped(item.value.id, true));
    const substitute = change((entry: Substitute) => shoppingApi.substitute(item.value.id, entry));
    const setQuantity = change((quantity: string | null) => shoppingApi.setQuantity(item.value.id, quantity));
    const remove = change(() => shoppingApi.removeItem(item.value.id));

    return {
        isChecked,
        isSkipped,
        isSettled,
        asksKind,
        name,
        outcome,
        check,
        reopen,
        skip,
        substitute,
        setQuantity,
        remove,
    };
}
