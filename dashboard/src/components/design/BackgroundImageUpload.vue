<script setup lang="ts">
import { ImagePlus } from '@lucide/vue'
import { computed, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { usePageDraftStore } from '@/stores/pageDraft'
import MediaPickerDialog from '@/components/media/MediaPickerDialog.vue'
import MediaDropTarget from '@/components/media/MediaDropTarget.vue'
import type { StagedMedia } from '@/api/media'

const { t } = useI18n()
const picker = useTemplateRef<InstanceType<typeof MediaPickerDialog>>('picker')
const draftStore = usePageDraftStore()
const canWriteMedia = computed(() => draftStore.page?.permissions.media.write ?? false)
const backgroundError = computed(() => {
  void draftStore.isValid
  return draftStore.errors['design.background']
})
function onSelected(media: StagedMedia) {
  draftStore.patchPage(
    {
      background_url: media.url,
      background_asset_key: media.key,
      background_mime_type: media.mime_type,
      theme_config: { background: 'custom' },
    },
    'immediate',
  )
}

function deleteBackground() {
  draftStore.patchPage(
    {
      background_url: null,
      background_asset_key: null,
      background_mime_type: null,
      theme_config: { background: 'gradient' },
    },
    'immediate',
  )
}

function isVideo(url: string | null) {
  if (!url) return false
  return (
    draftStore.page?.background_mime_type?.startsWith('video/') ||
    url.endsWith('.mp4') ||
    url.endsWith('.webm')
  )
}
</script>

<template>
  <div class="card background-upload">
    <MediaDropTarget
      kind="background"
      :picker="picker"
      radius="var(--radius-md)"
    >
      <div class="background-upload__preview">
        <template v-if="draftStore.page?.background_url">
          <video
            v-if="isVideo(draftStore.page.background_url)"
            :src="draftStore.page.background_url"
            class="background-upload__media"
            autoplay
            loop
            muted
            playsinline
          ></video>
          <img
            v-else
            :src="draftStore.page.background_url"
            class="background-upload__media"
            alt="Custom background"
          />
        </template>
        <div
          v-else
          class="background-upload__placeholder"
        >
          <ImagePlus
            :size="32"
            :stroke-width="1.5"
            aria-hidden="true"
          />
        </div>
      </div>
    </MediaDropTarget>

    <div class="background-upload__actions">
      <template v-if="canWriteMedia">
        <MediaPickerDialog
          ref="picker"
          kind="background"
          @selected="onSelected"
        />

        <button
          v-if="draftStore.page?.background_url"
          class="btn btn-ghost"
          :disabled="draftStore.uploadCount > 0"
          @click="deleteBackground"
        >
          {{ t('theme.delete_background') }}
        </button>
      </template>

      <p
        v-if="backgroundError"
        class="form-error"
      >
        {{ t('theme.background_required') }}
      </p>

      <small
        v-if="canWriteMedia"
        class="background-upload__formats"
        >{{ t('theme.background_supported_formats') }}</small
      >
    </div>
  </div>
</template>

<style scoped>
.background-upload {
  display: flex;
  align-items: center;
  gap: 16px;
  margin-top: 16px;
}

.background-upload__preview {
  width: 96px;
  height: 128px;
  border-radius: var(--radius-md);
  overflow: hidden;
  background: var(--secondary);
  flex-shrink: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  position: relative;
  box-shadow: 0 0 0 1px var(--border);
}

.background-upload__media {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.background-upload__placeholder {
  color: var(--muted-foreground);
}

.background-upload__actions {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
}

.background-upload__upload-control {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 4px;
}

.background-upload__formats {
  color: var(--muted-foreground);
  font-size: 0.75rem;
}
</style>
