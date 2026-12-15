<script setup lang="ts">
import { PhImageSquare, PhUser } from '@phosphor-icons/vue'
import { computed, useTemplateRef, type ComponentPublicInstance } from 'vue'
import { useI18n } from 'vue-i18n'
import { usePageDraftStore } from '@/stores/pageDraft'
import { usePreviewAvatarTarget } from '@/composables/usePreviewLinkNavigation'
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import MediaPickerDialog from '@/components/media/MediaPickerDialog.vue'
import MediaDropTarget from '@/components/media/MediaDropTarget.vue'
import type { StagedMedia } from '@/api/media'

const { t } = useI18n()
const picker = useTemplateRef<InstanceType<typeof MediaPickerDialog>>('picker')
const draftStore = usePageDraftStore()
usePreviewAvatarTarget('profile-image', useTemplateRef<ComponentPublicInstance>('card'))
const canWriteMedia = computed(() => draftStore.page?.permissions.media.write ?? false)
function onSelected(media: StagedMedia) {
  draftStore.patchPage({ image_url: media.url, image_asset_key: media.key }, 'immediate')
}

function deleteImage() {
  draftStore.patchPage({ image_url: null, image_asset_key: null })
}
</script>

<template>
  <BorderHeadingCard
    ref="card"
    :icon="PhImageSquare"
    :title="t('media.kind.profile-image')"
  >
    <div class="image-upload">
      <MediaDropTarget
        kind="profile-image"
        :picker="picker"
        radius="50%"
      >
        <div class="image-upload__preview">
          <img
            v-if="draftStore.page?.image_url"
            :src="draftStore.page.image_url"
            class="image-upload__img"
            alt="Profile photo"
          />
          <div
            v-else
            class="image-upload__placeholder"
          >
            <PhUser
              :size="32"
              :stroke-width="1.5"
              aria-hidden="true"
            />
          </div>
        </div>
      </MediaDropTarget>

      <div
        v-if="canWriteMedia"
        class="image-upload__actions"
      >
        <MediaPickerDialog
          ref="picker"
          kind="profile-image"
          @selected="onSelected"
        />
        <button
          v-if="draftStore.page?.image_url"
          class="btn btn-ghost"
          :disabled="draftStore.uploadCount > 0"
          @click="deleteImage"
        >
          {{ t('profile.delete_image') }}
        </button>
      </div>
    </div>
  </BorderHeadingCard>
</template>

<style scoped>
.image-upload {
  display: flex;
  align-items: center;
  gap: 16px;
  padding-top: 16px;
}

.image-upload__preview {
  width: 72px;
  height: 72px;
  border-radius: 50%;
  overflow: hidden;
  background: var(--secondary);
  flex-shrink: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  position: relative;
  border: 1px solid var(--border);
  box-shadow: 0 0 0 3px color-mix(in oklch, var(--primary) 18%, transparent);
  transition:
    border-color var(--transition),
    box-shadow var(--transition);
}

.image-upload__preview:hover {
  border-color: var(--primary);
  box-shadow: 0 0 0 3px color-mix(in oklch, var(--primary) 28%, transparent);
}

.image-upload__img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.image-upload__placeholder {
  color: var(--muted-foreground);
  animation: placeholder-pulse 3s ease-in-out infinite;
}

@keyframes placeholder-pulse {
  0%,
  100% {
    opacity: 0.5;
  }
  50% {
    opacity: 0.8;
  }
}

.image-upload__actions {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
}
</style>
