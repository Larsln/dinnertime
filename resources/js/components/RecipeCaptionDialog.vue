<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import DialogPanel from '@/components/ui/DialogPanel.vue';

/**
 * Shows the caption of the video a recipe was imported from, which the
 * server keeps because platforms take videos down.
 */
const open = defineModel<boolean>('open', { required: true });

defineProps<{ caption: string }>();

const { t } = useI18n();
</script>

<template>
    <DialogPanel v-model:open="open" :title="t('recipes.caption')" :close-label="t('common.close')" size="lg">
        <p class="text-sm break-words whitespace-pre-line">{{ caption }}</p>
    </DialogPanel>
</template>
