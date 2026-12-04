<script setup lang="ts">
import { RouterLink } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { useQuery } from '@tanstack/vue-query';
import { ChevronRight, Soup } from 'lucide-vue-next';
import { pantryApi } from '@/api/planning';
import { useAmounts } from '@/composables/useAmounts';
import { formatDay } from '@/lib/format';
import StatusBadge from '@/components/ui/StatusBadge.vue';

/**
 * What is left in opened packages with nothing planned for it, and the
 * dishes that would use it up before it spoils. Shows nothing while there
 * are no such rests.
 */
const { t, locale } = useI18n();
const { amount } = useAmounts();

const rests = useQuery({ queryKey: ['pantry', 'rests'], queryFn: pantryApi.rests });
</script>

<template>
    <section
        v-if="rests.data.value?.rests.length"
        class="mb-6 rounded-card border border-line bg-accent-soft p-4"
    >
        <h2 class="flex items-center gap-2 font-display text-lg font-bold text-ink">
            <Soup class="size-5 text-accent" />{{ t('pantry.rests.title') }}
        </h2>
        <p class="text-sm text-ink-muted">{{ t('pantry.rests.hint') }}</p>
        <ul class="mt-3 flex flex-wrap gap-2">
            <li v-for="rest in rests.data.value.rests" :key="rest.id">
                <StatusBadge tone="warning">
                    {{ rest.product.name }} {{ amount(rest.amount, rest.product.base_unit) }}
                    <template v-if="rest.expires_on">
                        · {{ t('pantry.expires', { date: formatDay(rest.expires_on, locale) }) }}
                    </template>
                </StatusBadge>
            </li>
        </ul>
        <ul
            v-if="rests.data.value.recipes.length"
            class="mt-3 divide-y divide-line rounded-tile border border-line bg-surface"
        >
            <li v-for="row in rests.data.value.recipes" :key="row.recipe.id">
                <RouterLink
                    :to="{ name: 'recipe', params: { id: row.recipe.id } }"
                    class="flex items-center gap-3 px-3 py-2.5 hover:bg-sunken"
                >
                    <img
                        v-if="row.recipe.cover_url"
                        :src="row.recipe.cover_url"
                        alt=""
                        class="size-12 shrink-0 rounded-field object-cover"
                        loading="lazy"
                    />
                    <span class="min-w-0 flex-1">
                        <span class="block truncate font-medium text-ink">{{ row.recipe.title }}</span>
                        <span class="block text-sm text-ink-muted">
                            {{
                                t('pantry.rests.uses', {
                                    products: row.uses.map((use) => use.name).join(', '),
                                })
                            }}
                            ·
                            {{
                                row.missing_count === 0
                                    ? t('pantry.rests.allThere')
                                    : t('pantry.rests.missing', row.missing_count)
                            }}
                        </span>
                    </span>
                    <ChevronRight class="size-4 shrink-0 text-ink-muted" />
                </RouterLink>
            </li>
        </ul>
        <p v-else class="mt-3 text-sm text-ink-muted">{{ t('pantry.rests.noRecipes') }}</p>
    </section>
</template>
