<script setup lang="ts">
import { useId } from 'vue';
import FieldLabel from './FieldLabel.vue';

/**
 * Time of day as hours and minutes, written `HH:MM`.
 */
const model = defineModel<string>({ required: true });

withDefaults(defineProps<{ label?: string; disabled?: boolean }>(), { label: undefined, disabled: false });

const id = useId();
</script>

<template>
    <div>
        <FieldLabel v-if="label" :for="id">{{ label }}</FieldLabel>
        <input
            :id="id"
            v-model.lazy="model"
            type="time"
            required
            :disabled="disabled"
            class="h-10 rounded-field border border-line-strong bg-surface px-3 text-sm text-ink tabular-nums focus:border-accent focus:ring-2 focus:ring-accent/20 focus:outline-none disabled:opacity-50"
        />
    </div>
</template>
