import { useI18n } from 'vue-i18n';
import { useMutation, useQueryClient } from '@tanstack/vue-query';
import { productsApi } from '@/api/products';
import type { Product, StockLevel } from '@/api/types';
import { useToasts } from '@/composables/useToasts';

/**
 * Says how much there is of a staple, which is counted roughly: there,
 * running low or out. Shopping lists follow on the server.
 */
export function useStockLevel() {
    const { t } = useI18n();
    const { showError } = useToasts();
    const queryClient = useQueryClient();

    const levels: { value: StockLevel; label: string }[] = [
        { value: 'there', label: t('pantry.staples.there') },
        { value: 'low', label: t('pantry.staples.low') },
        { value: 'out', label: t('pantry.staples.out') },
    ];

    const setLevel = useMutation({
        mutationFn: ({ product, level }: { product: Pick<Product, 'id'>; level: StockLevel }) =>
            productsApi.update(product.id, { stock_level: level }),
        onSuccess: () => {
            queryClient.invalidateQueries({ queryKey: ['pantry'] });
            queryClient.invalidateQueries({ queryKey: ['shopping-list'] });
            queryClient.invalidateQueries({ queryKey: ['products'] });
        },
        onError: showError,
    });

    return { levels, setLevel };
}
