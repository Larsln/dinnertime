<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { useMutation } from '@tanstack/vue-query';
import { useToasts } from '@/composables/useToasts';
import { DEFAULT_CHECK_TIME } from '@/lib/mealCheck';
import { useSessionStore } from '@/stores/session';
import SwitchField from '@/components/ui/SwitchField.vue';
import TimeField from '@/components/ui/TimeField.vue';

/**
 * Whether and from which time of day the signed-in member is asked how
 * today's meal was. Every member decides this for themselves.
 */
const { t } = useI18n();
const { showError } = useToasts();
const session = useSessionStore();

const save = useMutation({ mutationFn: session.setMealCheckTime, onError: showError });

const isAsked = computed({
    get: () => (session.user?.meal_check_time ?? null) !== null,
    set: (asked: boolean) => save.mutate(asked ? DEFAULT_CHECK_TIME : null),
});

const time = computed({
    get: () => session.user?.meal_check_time ?? DEFAULT_CHECK_TIME,
    set: (value: string) => {
        if (value) {
            save.mutate(value);
        }
    },
});
</script>

<template>
    <section class="rounded-card border border-line bg-surface p-4">
        <SwitchField v-model="isAsked" :label="t('mealCheck.setting')" :hint="t('mealCheck.settingHint')" />
        <TimeField v-if="isAsked" v-model="time" class="mt-2" :label="t('mealCheck.time')" />
    </section>
</template>
