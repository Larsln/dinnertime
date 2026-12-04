<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useMutation, useQueryClient } from '@tanstack/vue-query';
import { mealPlanApi } from '@/api/planning';
import { recipesApi } from '@/api/recipes';
import type { MealPlanEntry, PortionVerdict } from '@/api/types';
import { useToasts } from '@/composables/useToasts';
import RatingControl from '@/components/RatingControl.vue';
import AppButton from '@/components/ui/AppButton.vue';
import ChoiceChips from '@/components/ui/ChoiceChips.vue';
import DialogPanel from '@/components/ui/DialogPanel.vue';
import FieldLabel from '@/components/ui/FieldLabel.vue';

/**
 * Says how a meal was once it is eaten: stars for the recipe and how
 * the portion was, both optional. Saving marks the meal as cooked, which
 * takes its ingredients out of the pantry as the recipe says, unless that
 * was said while cooking.
 */
const VERDICTS: PortionVerdict[] = ['too_small', 'right', 'too_big'];

const open = defineModel<boolean>('open', { required: true });

const props = defineProps<{ entry: MealPlanEntry }>();

const { t } = useI18n();
const { showError } = useToasts();
const queryClient = useQueryClient();

const rating = ref<number | null>(null);
const verdict = ref<PortionVerdict | null>(null);

const verdictOptions = computed(() =>
    VERDICTS.map((value) => ({ value, label: t(`plan.portion.${value}`) })),
);

watch(open, (isOpen) => {
    if (isOpen) {
        rating.value = null;
        verdict.value = null;
    }
});

const save = useMutation({
    mutationFn: async () => {
        await mealPlanApi.update(props.entry.id, { cooked: true });
        await Promise.all([
            rating.value === null ? null : recipesApi.rate(props.entry.recipe.id, rating.value),
            verdict.value === null ? null : mealPlanApi.setPortionFeedback(props.entry.id, verdict.value),
        ]);
    },
    onSuccess: () => {
        queryClient.invalidateQueries({ queryKey: ['meal-plan'] });
        queryClient.invalidateQueries({ queryKey: ['shopping-list'] });
        queryClient.invalidateQueries({ queryKey: ['pantry'] });
        queryClient.invalidateQueries({ queryKey: ['recipe'] });
        queryClient.invalidateQueries({ queryKey: ['recipes'] });
        open.value = false;
    },
    onError: showError,
});
</script>

<template>
    <DialogPanel
        v-model:open="open"
        :title="t('mealCheck.question', { title: entry.recipe.title })"
        :close-label="t('common.close')"
    >
        <div>
            <FieldLabel>{{ t('recipes.rating') }}</FieldLabel>
            <RatingControl v-model="rating" :label="t('recipes.rating')" />
        </div>
        <div>
            <FieldLabel>{{ t('plan.portion.label') }}</FieldLabel>
            <ChoiceChips v-model="verdict" :label="t('plan.portion.label')" :options="verdictOptions" />
        </div>
        <template #actions>
            <AppButton variant="primary" :disabled="save.isPending.value" @click="save.mutate()">
                {{ t('common.save') }}
            </AppButton>
        </template>
    </DialogPanel>
</template>
