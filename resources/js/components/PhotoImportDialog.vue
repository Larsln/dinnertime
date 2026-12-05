<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useMutation, useQueryClient } from '@tanstack/vue-query';
import { ImagePlus } from 'lucide-vue-next';
import { importsApi } from '@/api/recipes';
import { useToasts } from '@/composables/useToasts';
import { shrinkPhoto } from '@/lib/shrinkPhoto';
import PhotoImportPages, { type PhotoPage } from '@/components/PhotoImportPages.vue';
import AppButton from '@/components/ui/AppButton.vue';
import DialogPanel from '@/components/ui/DialogPanel.vue';
import FileButton from '@/components/ui/FileButton.vue';
import SelectField from '@/components/ui/SelectField.vue';

/**
 * Collects photos of cookbook pages or handwritten recipes and imports
 * them together. A page can hold several recipes and a recipe can run
 * over several pages, so the photos are kept in reading order.
 */
const MAX_PHOTOS = 12;
const DISH_COUNTS = [1, 2, 3, 4, 5, 6, 7, 8].map((count) => ({ value: count, label: String(count) }));

const open = defineModel<boolean>('open', { required: true });

const { t } = useI18n();
const { showError } = useToasts();
const queryClient = useQueryClient();

const pages = ref<PhotoPage[]>([]);
const dishCount = ref<number | null>(null);
let nextId = 0;

const isFull = computed(() => pages.value.length >= MAX_PHOTOS);

function add(files: File[]): void {
    const added = files.slice(0, MAX_PHOTOS - pages.value.length).map((file) => ({
        id: nextId++,
        file,
        preview: URL.createObjectURL(file),
    }));
    pages.value = [...pages.value, ...added];
}

function clear(): void {
    pages.value.forEach((page) => URL.revokeObjectURL(page.preview));
    pages.value = [];
    dishCount.value = null;
}

watch(open, (isOpen) => {
    if (!isOpen) {
        clear();
    }
});

const create = useMutation({
    mutationFn: async () =>
        importsApi.createFromPhotos(
            await Promise.all(pages.value.map((page) => shrinkPhoto(page.file))),
            dishCount.value,
        ),
    onSuccess: () => {
        open.value = false;
        queryClient.invalidateQueries({ queryKey: ['imports'] });
    },
    onError: showError,
});
</script>

<template>
    <DialogPanel
        v-model:open="open"
        size="lg"
        :title="t('imports.photo.title')"
        :description="t('imports.photo.description')"
        :close-label="t('common.close')"
    >
        <PhotoImportPages v-if="pages.length > 0" v-model="pages" />
        <div class="flex flex-wrap items-end justify-between gap-3">
            <FileButton accept="image/*" multiple :disabled="isFull" @select-all="add">
                <ImagePlus class="size-4" />
                {{ pages.length === 0 ? t('imports.photo.choose') : t('imports.photo.more') }}
            </FileButton>
            <SelectField
                v-model="dishCount"
                class="w-36"
                :options="DISH_COUNTS"
                :label="t('imports.photo.recipes')"
                :placeholder="t('imports.dishesAutomatic')"
                :empty-label="t('imports.dishesAutomatic')"
            />
        </div>
        <p v-if="isFull" class="text-sm text-ink-muted">
            {{ t('imports.photo.full', { count: MAX_PHOTOS }) }}
        </p>
        <template #actions>
            <AppButton
                variant="primary"
                :disabled="pages.length === 0 || create.isPending.value"
                @click="create.mutate()"
            >
                {{ create.isPending.value ? t('imports.photo.uploading') : t('imports.submit') }}
            </AppButton>
        </template>
    </DialogPanel>
</template>
