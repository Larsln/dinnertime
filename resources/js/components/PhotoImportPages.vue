<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { ChevronLeft, ChevronRight, X } from 'lucide-vue-next';
import AppButton from '@/components/ui/AppButton.vue';

/**
 * Photographed pages in reading order, which can be reordered and removed.
 */
export interface PhotoPage {
    id: number;
    file: File;
    preview: string;
}

const pages = defineModel<PhotoPage[]>({ required: true });

const { t } = useI18n();

function move(index: number, offset: number): void {
    const moved = [...pages.value];
    moved.splice(index + offset, 0, ...moved.splice(index, 1));
    pages.value = moved;
}

function remove(removed: PhotoPage): void {
    URL.revokeObjectURL(removed.preview);
    pages.value = pages.value.filter((page) => page.id !== removed.id);
}
</script>

<template>
    <ol class="grid grid-cols-3 gap-3">
        <li
            v-for="(page, index) in pages"
            :key="page.id"
            class="rounded-card border border-line bg-sunken p-1.5"
        >
            <img
                :src="page.preview"
                :alt="t('imports.photo.page', { number: index + 1 })"
                class="aspect-[3/4] w-full rounded object-cover"
            />
            <div class="mt-1 flex items-center justify-between">
                <AppButton
                    size="icon"
                    variant="ghost"
                    :disabled="index === 0"
                    :aria-label="t('imports.photo.earlier')"
                    @click="move(index, -1)"
                >
                    <ChevronLeft class="size-4" />
                </AppButton>
                <span class="text-sm font-medium text-ink-muted">{{ index + 1 }}</span>
                <AppButton
                    size="icon"
                    variant="ghost"
                    :disabled="index === pages.length - 1"
                    :aria-label="t('imports.photo.later')"
                    @click="move(index, 1)"
                >
                    <ChevronRight class="size-4" />
                </AppButton>
                <AppButton
                    size="icon"
                    variant="ghost"
                    :aria-label="t('imports.photo.remove')"
                    @click="remove(page)"
                >
                    <X class="size-4" />
                </AppButton>
            </div>
        </li>
    </ol>
</template>
