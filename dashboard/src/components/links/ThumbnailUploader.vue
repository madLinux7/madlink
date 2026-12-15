<script setup lang="ts">
import { computed, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import MediaPickerDialog from '@/components/media/MediaPickerDialog.vue'
import MediaDropTarget from '@/components/media/MediaDropTarget.vue'
import { usePageDraftStore } from '@/stores/pageDraft'
import type { StagedMedia } from '@/api/media'

defineProps<{
  thumbnailUrl: string | null | undefined
  /** Optional inline styles applied to the preview image (e.g. borderRadius for shape preview) */
  previewStyle?: Record<string, string>
}>()

const emit = defineEmits<{
  selected: [media: StagedMedia]
  delete: []
}>()

const { t } = useI18n()
const picker = useTemplateRef<InstanceType<typeof MediaPickerDialog>>('picker')
const draftStore = usePageDraftStore()
const canWriteMedia = computed(() => draftStore.page?.permissions.media.write ?? false)
</script>

<template>
  <div class="form-field">
    <label class="madlink-dense-label">{{ t('links.thumbnail') }}</label>
    <div class="thumb-upload-row">
      <MediaDropTarget
        kind="link-thumbnail"
        :picker="picker"
      >
        <div :class="thumbnailUrl ? 'thumb-upload-preview' : 'thumb-upload-preview empty'">
          <img
            v-if="thumbnailUrl"
            :src="thumbnailUrl"
            :style="previewStyle"
            class="thumb-upload-img"
            alt=""
          />
        </div>
      </MediaDropTarget>

      <div
        v-if="canWriteMedia"
        class="thumb-upload-actions"
      >
        <MediaPickerDialog
          ref="picker"
          kind="link-thumbnail"
          @selected="emit('selected', $event)"
        />
        <button
          v-if="thumbnailUrl"
          class="btn btn-danger-ghost"
          @click="emit('delete')"
        >
          {{ t('links.remove_thumbnail') }}
        </button>
      </div>
    </div>
  </div>
</template>

<style scoped>
.thumb-upload-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
}

.thumb-upload-preview {
  flex: 0 1 10rem;
  inline-size: 10rem;
  max-inline-size: 100%;
  aspect-ratio: 1;
  border-radius: var(--radius-sm);
  overflow: hidden;
  border: 1px solid var(--border);
  background: var(--secondary);
}

.thumb-upload-preview.empty {
  flex-basis: 64px;
  inline-size: 64px;
}

.thumb-upload-img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}

.thumb-upload-actions {
  display: flex;
  flex: 1 1 12rem;
  flex-wrap: wrap;
  min-inline-size: 0;
  gap: 6px;
}
</style>
