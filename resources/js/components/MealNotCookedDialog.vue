<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { useMutation, useQueryClient } from '@tanstack/vue-query';
import { CalendarClock, CalendarX } from 'lucide-vue-next';
import { mealPlanApi } from '@/api/planning';
import type { MealPlanEntry } from '@/api/types';
import { useToasts } from '@/composables/useToasts';
import MealPostponeForm from '@/components/MealPostponeForm.vue';
import AppButton from '@/components/ui/AppButton.vue';
import DialogPanel from '@/components/ui/DialogPanel.vue';

/**
 * What to do with a meal that was not cooked on its day: move it alone to
 * another day, move the whole plan on by a day, or drop the meal and keep
 * what was bought for it.
 */
const open = defineModel<boolean>('open', { required: true });

const props = defineProps<{ entry: MealPlanEntry }>();

const { t } = useI18n();
const { showError, showSuccess } = useToasts();
const queryClient = useQueryClient();

const MESSAGES = { shift: 'mealCheck.shifted', skip: 'mealCheck.skipped', move: 'mealCheck.moved' };

const settle = useMutation({
    mutationFn: async (choice: 'shift' | 'skip' | { date: string }) => {
        if (choice === 'shift') {
            await mealPlanApi.shift(props.entry.date, 1);
        } else if (choice === 'skip') {
            await mealPlanApi.skip(props.entry.id);
        } else {
            await mealPlanApi.update(props.entry.id, choice);
        }
    },
    onSuccess: (_, choice) => {
        queryClient.invalidateQueries({ queryKey: ['meal-plan'] });
        queryClient.invalidateQueries({ queryKey: ['shopping-list'] });
        queryClient.invalidateQueries({ queryKey: ['pantry'] });
        showSuccess(t(MESSAGES[typeof choice === 'string' ? choice : 'move']));
        open.value = false;
    },
    onError: showError,
});
</script>

<template>
    <DialogPanel v-model:open="open" :title="t('mealCheck.notCooked')" :close-label="t('common.close')">
        <MealPostponeForm
            :entry="entry"
            :disabled="settle.isPending.value"
            @move="settle.mutate({ date: $event })"
        />
        <div class="space-y-1 border-t border-line pt-4">
            <AppButton class="w-full" :disabled="settle.isPending.value" @click="settle.mutate('shift')">
                <CalendarClock class="size-4" />{{ t('mealCheck.shift') }}
            </AppButton>
            <p class="text-sm text-ink-muted">{{ t('mealCheck.shiftHint') }}</p>
        </div>
        <div class="space-y-1">
            <AppButton class="w-full" :disabled="settle.isPending.value" @click="settle.mutate('skip')">
                <CalendarX class="size-4" />{{ t('mealCheck.skip') }}
            </AppButton>
            <p class="text-sm text-ink-muted">{{ t('mealCheck.skipHint') }}</p>
        </div>
    </DialogPanel>
</template>
