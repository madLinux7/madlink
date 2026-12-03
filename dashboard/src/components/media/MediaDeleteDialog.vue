<script setup lang="ts">
import { computed } from 'vue'
import {
  DialogRoot,
  DialogPortal,
  DialogOverlay,
  DialogContent,
  DialogTitle,
  DialogDescription,
} from 'reka-ui'
import DialogCloseButton from '@/components/ui/DialogCloseButton.vue'
import { useI18n } from 'vue-i18n'
import type { MediaDeletionPreview } from '@/api/media'
import { bytesToHumanReadable } from '@/utils/bytesToHumanReadable'
const props = defineProps<{ preview: MediaDeletionPreview | null; busy: boolean }>()
const emit = defineEmits<{ close: []; confirm: []; restoreFocus: [] }>()
const { t, locale, n } = useI18n()
const bytes = computed(() => props.preview?.items.reduce((sum, item) => sum + item.bytes, 0) ?? 0)
</script>
<template>
  <DialogRoot
    :open="Boolean(preview)"
    @update:open="
      (value) => {
        if (!value && !busy) emit('close')
      }
    "
  >
    <DialogPortal>
      <DialogOverlay class="dialog-overlay" />
      <Transition name="collapse">
        <DialogContent
          v-if="preview"
          @close-auto-focus.prevent="emit('restoreFocus')"
          class="dialog-content media-delete"
          @escape-key-down="
            (event) => {
              if (busy) event.preventDefault()
            }
          "
          @pointer-down-outside="
            (event) => {
              if (busy) event.preventDefault()
            }
          "
          @interact-outside="
            (event) => {
              if (busy) event.preventDefault()
            }
          "
        >
          <div class="media-delete__header">
            <DialogTitle>{{ t('media.delete_title') }}</DialogTitle>
            <DialogCloseButton
              :disabled="busy"
              @click="emit('close')"
            />
          </div>
          <DialogDescription>{{ t('media.delete_description') }}</DialogDescription>
          <p>
            {{
              t('media.delete_total', {
                count: n(preview.items.length),
                size: bytesToHumanReadable(bytes, locale),
              })
            }}
          </p>
          <div
            class="media-delete__list"
            tabindex="0"
            :aria-label="t('media.affected_files')"
          >
            <p v-if="!preview.items.length">{{ t('media.no_unused') }}</p>
            <ol
              v-else
              class="numbered-list"
            >
              <li
                v-for="item in preview.items"
                :key="item.id"
              >
                <strong>{{ item.display_name }}</strong> —
                {{ bytesToHumanReadable(item.bytes, locale) }}
                <ol
                  v-if="item.pages.length"
                  class="numbered-list"
                >
                  <li
                    v-for="affected in item.pages"
                    :key="affected.id"
                  >
                    {{ affected.title || affected.slug }} ({{ affected.slug }})
                  </li>
                </ol>
                <span v-else>{{ t('media.no_usages') }}</span>
              </li>
            </ol>
          </div>
          <div class="media-delete__footer">
            <button
              class="btn btn-secondary"
              :disabled="busy"
              @click="emit('close')"
            >
              {{ t('common.cancel') }}
            </button>
            <button
              class="btn btn-danger"
              :disabled="busy || !preview.items.length"
              @click="emit('confirm')"
            >
              {{ busy ? t('media.deleting') : t('media.delete_confirm') }}
            </button>
          </div>
        </DialogContent>
      </Transition>
    </DialogPortal>
  </DialogRoot>
</template>
<style scoped>
.media-delete {
  width: min(640px, calc(100vw - 32px));
  max-height: calc(100dvh - 32px);
  display: flex;
  flex-direction: column;
  gap: 16px;
}
.media-delete__header,
.media-delete__footer {
  display: flex;
  justify-content: space-between;
  gap: 12px;
  flex-shrink: 0;
}
.media-delete__list {
  overflow-y: auto;
  min-height: 0;
  overflow-wrap: anywhere;
}
.media-delete__footer {
  justify-content: flex-end;
  flex-wrap: wrap;
}
</style>
