<script setup lang="ts">
import {
  DialogRoot,
  DialogPortal,
  DialogOverlay,
  DialogContent,
  DialogTitle,
  DialogDescription,
} from 'reka-ui'
import DialogCloseButton from '@/components/ui/DialogCloseButton.vue'
import MediaUsagePopover from './MediaUsagePopover.vue'
import type { MediaItem } from '@/api/media'
import { bytesToHumanReadable } from '@/utils/bytesToHumanReadable'
import { useI18n } from 'vue-i18n'
defineProps<{ item: MediaItem | null }>()
const emit = defineEmits<{ close: []; restoreFocus: [] }>()
const { t, locale } = useI18n()
</script>
<template>
  <DialogRoot
    :open="Boolean(item)"
    @update:open="
      (value) => {
        if (!value) emit('close')
      }
    "
  >
    <DialogPortal>
      <DialogOverlay class="dialog-overlay" />
      <Transition name="collapse">
        <DialogContent
          v-if="item"
          @close-auto-focus.prevent="emit('restoreFocus')"
          class="dialog-content media-preview"
        >
          <div class="media-preview__header">
            <div>
              <DialogTitle class="media-preview__title">{{ item.display_name }}</DialogTitle>
              <DialogDescription
                >{{ bytesToHumanReadable(item.bytes, locale) }} · {{ item.mime_type
                }}<template v-if="item.width && item.height">
                  · {{ item.width }} × {{ item.height }}</template
                ></DialogDescription
              >
            </div>
            <DialogCloseButton @click="emit('close')" />
          </div>
          <video
            v-if="item.mime_type.startsWith('video/')"
            :src="item.url"
            controls
            playsinline
            preload="metadata"
            class="media-preview__asset"
          />
          <img
            v-else
            :src="item.url"
            :alt="item.display_name"
            class="media-preview__asset"
          />
          <MediaUsagePopover :usages="item.usages" />
          <span v-if="item.draft_reserved">{{ t('media.draft_reserved') }}</span>
        </DialogContent>
      </Transition>
    </DialogPortal>
  </DialogRoot>
</template>
<style scoped>
.media-preview {
  width: calc(100vw - 32px);
  max-width: 1200px;
  max-height: calc(100dvh - 32px);
  overflow-y: auto;
  display: grid;
  gap: 16px;
}
.media-preview__header {
  display: flex;
  justify-content: space-between;
  gap: 12px;
}
.media-preview__title {
  overflow-wrap: anywhere;
}
.media-preview__asset {
  display: block;
  width: 100%;
  max-height: 72dvh;
  object-fit: contain;
  min-height: 0;
}
</style>
