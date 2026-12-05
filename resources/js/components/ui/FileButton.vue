<script setup lang="ts">
import { useTemplateRef } from 'vue';
import AppButton from './AppButton.vue';

/**
 * Button that opens the file chooser and reports the chosen file, or all
 * chosen files when several can be picked.
 */
withDefaults(defineProps<{ accept: string; multiple?: boolean }>(), { multiple: false });

const emit = defineEmits<{ select: [file: File]; selectAll: [files: File[]] }>();

const input = useTemplateRef<HTMLInputElement>('input');

function onChange(event: Event): void {
    const target = event.target as HTMLInputElement;
    const files = Array.from(target.files ?? []);
    const [first] = files;
    target.value = '';

    if (first) {
        emit('select', first);
        emit('selectAll', files);
    }
}
</script>

<template>
    <AppButton @click="input?.click()">
        <slot />
        <input
            ref="input"
            type="file"
            :accept="accept"
            :multiple="multiple"
            class="hidden"
            @change="onChange"
        />
    </AppButton>
</template>
