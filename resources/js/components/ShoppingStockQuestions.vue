<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { useMutation, useQueryClient } from '@tanstack/vue-query';
import { shoppingApi } from '@/api/planning';
import type { BaseUnit, ShoppingAmounts, ShoppingList, StockAnswer, StockQuestion } from '@/api/types';
import { useAmounts } from '@/composables/useAmounts';
import { useToasts } from '@/composables/useToasts';
import AppButton from '@/components/ui/AppButton.vue';

/**
 * Asks about stock that is counted in another measure than the meals
 * need, such as 700 g at home where a recipe asks for four pieces. The
 * household says whether it is enough: then nothing is bought for the
 * need and the stock is set aside. An answer can be taken back as long
 * as it holds.
 */
interface Row {
    productId: number;
    name: string;
    need: string | null;
    stock: string;
    question: StockQuestion;
}

const props = defineProps<{ list: ShoppingList }>();

const { t } = useI18n();
const { amount } = useAmounts();
const { showError } = useToasts();
const queryClient = useQueryClient();

function needOf(amounts: ShoppingAmounts, baseUnit: BaseUnit, question: StockQuestion): string | null {
    if (question.stock_in_pieces) {
        return amounts.needed_amount === null ? null : amount(amounts.needed_amount, baseUnit);
    }

    return amounts.extra_amounts.map((extra) => `${extra.quantity} ${extra.unit_code}`).join(' + ') || null;
}

function row(
    productId: number,
    name: string,
    baseUnit: BaseUnit,
    question: StockQuestion,
    amounts: ShoppingAmounts | null,
): Row {
    return {
        productId,
        name,
        need: amounts ? needOf(amounts, baseUnit, question) : null,
        stock: amount(question.stock_amount, question.stock_in_pieces ? 'piece' : baseUnit),
        question,
    };
}

const rows = computed(() => {
    const found: Row[] = [];

    for (const item of props.list.items) {
        const isOpen = item.checked_at === null && item.skipped_at === null;

        if (isOpen && item.product && item.stock_question) {
            found.push(
                row(item.product.id, item.product.name, item.product.base_unit, item.stock_question, item),
            );
        }

        for (const variant of isOpen ? item.variants : []) {
            if (variant.stock_question) {
                found.push(
                    row(variant.product_id, variant.name, variant.base_unit, variant.stock_question, variant),
                );
            }
        }
    }

    for (const need of props.list.in_stock) {
        if (need.stock_question) {
            found.push(row(need.product_id, need.name, need.base_unit, need.stock_question, null));
        }
    }

    return found.sort((a, b) => Number(a.question.answer !== null) - Number(b.question.answer !== null));
});

const answer = useMutation({
    mutationFn: (input: { productId: number; answer: StockAnswer | null }) =>
        shoppingApi.answerStock(props.list.id, input.productId, input.answer),
    onSuccess: (list) => queryClient.setQueryData(['shopping-list'], list),
    onError: showError,
});
</script>

<template>
    <section v-if="rows.length > 0" class="mb-6" :aria-label="t('shopping.stock.title')">
        <h2 class="mb-2 font-display text-xl font-bold text-ink">{{ t('shopping.stock.title') }}</h2>
        <ul class="divide-y divide-line overflow-hidden rounded-card border border-line bg-surface">
            <li
                v-for="entry in rows"
                :key="entry.productId"
                class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3"
            >
                <div class="min-w-0 flex-1 basis-56">
                    <p class="font-semibold text-ink">{{ entry.name }}</p>
                    <p class="text-sm text-ink-muted">
                        <template v-if="entry.question.answer === 'covered'">
                            {{ t('shopping.stock.covered', { stock: entry.stock }) }}
                        </template>
                        <template v-else-if="entry.question.answer === 'buy'">
                            {{ t('shopping.stock.bought', { stock: entry.stock }) }}
                        </template>
                        <template v-else-if="entry.need">
                            {{ t('shopping.stock.question', { need: entry.need, stock: entry.stock }) }}
                        </template>
                        <template v-else>
                            {{ t('shopping.stock.questionPlain', { stock: entry.stock }) }}
                        </template>
                    </p>
                </div>
                <div class="flex gap-2">
                    <AppButton
                        v-if="entry.question.answer !== null"
                        :disabled="answer.isPending.value"
                        @click="answer.mutate({ productId: entry.productId, answer: null })"
                    >
                        {{ t('shopping.stock.change') }}
                    </AppButton>
                    <template v-else>
                        <AppButton
                            :disabled="answer.isPending.value"
                            @click="answer.mutate({ productId: entry.productId, answer: 'buy' })"
                        >
                            {{ t('shopping.stock.buy') }}
                        </AppButton>
                        <AppButton
                            variant="primary"
                            :disabled="answer.isPending.value"
                            @click="answer.mutate({ productId: entry.productId, answer: 'covered' })"
                        >
                            {{ t('shopping.stock.enough') }}
                        </AppButton>
                    </template>
                </div>
            </li>
        </ul>
    </section>
</template>
