<script setup lang="ts">
import { Toggle } from 'reka-ui';

/**
 * Small chip that is switched on or off on its own.
 */
const pressed = defineModel<boolean>({ required: true });
</script>

<template>
    <Toggle
        v-model="pressed"
        class="cursor-pointer rounded-full border border-line-strong bg-surface px-2 py-0.5 text-xs text-ink-muted line-through transition-colors hover:bg-sunken focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent data-[state=on]:border-accent data-[state=on]:bg-accent-soft data-[state=on]:text-accent-deep data-[state=on]:no-underline"
    >
        <slot />
    </Toggle>
</template>
