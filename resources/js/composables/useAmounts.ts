import { useI18n } from 'vue-i18n';
import type { BaseUnit } from '@/api/types';
import { formatAmount } from '@/lib/format';

/**
 * Formats product amounts in the interface language. Stock states
 * itself whether it is counted in pieces instead of the base unit.
 */
export function useAmounts() {
    const { t, locale } = useI18n();

    return {
        amount: (value: number, baseUnit: BaseUnit) =>
            formatAmount(value, baseUnit, locale.value, t('units.piece')),
        stock: (item: { amount: number; in_pieces: boolean; product: { base_unit: BaseUnit } }) =>
            formatAmount(
                item.amount,
                item.in_pieces ? 'piece' : item.product.base_unit,
                locale.value,
                t('units.piece'),
            ),
    };
}
