<script setup lang="ts">
import { Primitive } from 'reka-ui';

/**
 * One choice in a list of things to do: a full-width row with an icon in
 * front of its label.
 */
withDefaults(defineProps<{ variant?: 'plain' | 'primary' | 'danger'; disabled?: boolean }>(), {
    variant: 'plain',
    disabled: false,
});

const VARIANTS = {
    plain: 'border border-line bg-surface text-ink hover:bg-sunken',
    primary: 'bg-accent text-on-accent hover:bg-accent-hover',
    danger: 'border border-line bg-surface text-danger-deep hover:bg-danger-soft',
};
</script>

<template>
    <Primitive
        as="button"
        type="button"
        :disabled="disabled"
        class="flex min-h-12 w-full cursor-pointer items-center gap-3 rounded-field px-4 py-2.5 text-left text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent disabled:cursor-not-allowed disabled:opacity-50"
        :class="VARIANTS[variant]"
    >
        <slot name="icon" />
        <span class="min-w-0 flex-1"><slot /></span>
    </Primitive>
</template>
