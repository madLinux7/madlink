<script setup lang="ts">
import { PhImage, PhCornersOut } from '@phosphor-icons/vue'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { StagedMedia } from '@/api/media'
import type { Link } from '@/types'
import LinkRadioField from './LinkRadioField.vue'
import ThumbnailUploader from './ThumbnailUploader.vue'

const props = defineProps<{ link: Partial<Link>; idPrefix: string }>()
const emit = defineEmits<{
  update: [data: Partial<Link>]
  selectThumbnail: [media: StagedMedia]
  deleteThumbnail: []
}>()

const { t } = useI18n()

const disabledReason = computed(() =>
  props.link.thumbnail_url ? null : t('links.thumbnail_required'),
)
const thumbPosition = computed(() => props.link.thumbnail_position ?? 'left')
const thumbType = computed(() => props.link.thumbnail_type ?? 'rect')
const thumbnailPositionOptions = computed(() => [
  { value: 'none', label: t('links.thumb_pos_none') },
  { value: 'left', label: t('links.thumb_pos_left') },
  { value: 'right', label: t('links.thumb_pos_right') },
])
const thumbnailTypeOptions = computed(() => [
  { value: 'rect', label: t('links.thumb_type_rect') },
  { value: 'rounded', label: t('links.thumb_type_rounded') },
  { value: 'round', label: t('links.thumb_type_round') },
])

/** CSS border-radius for live shape preview in the uploader */
const previewStyle = computed<Record<string, string>>(() => {
  const styles: Record<string, string> = {}
  if (thumbType.value === 'round') {
    styles.borderRadius = '50%'
  } else if (thumbType.value === 'rounded') {
    styles.borderRadius = '8px'
  }
  return styles
})
</script>

<template>
  <div class="link-button-fields">
    <ThumbnailUploader
      :thumbnail-url="link.thumbnail_url"
      :preview-style="previewStyle"
      @selected="(media) => emit('selectThumbnail', media)"
      @delete="emit('deleteThumbnail')"
    />

    <LinkRadioField
      :icon="PhImage"
      :id="`${idPrefix}-thumbnail-position`"
      :label="t('links.thumbnail_position')"
      :model-value="thumbPosition"
      :options="thumbnailPositionOptions"
      :disabled-reason="disabledReason"
      @update:model-value="
        emit('update', { thumbnail_position: $event as Link['thumbnail_position'] })
      "
    />

    <LinkRadioField
      :icon="PhCornersOut"
      :id="`${idPrefix}-thumbnail-type`"
      :label="t('links.thumbnail_type')"
      :model-value="thumbType"
      :options="thumbnailTypeOptions"
      :disabled-reason="disabledReason"
      @update:model-value="emit('update', { thumbnail_type: $event as Link['thumbnail_type'] })"
    />
  </div>
</template>

<style scoped>
.link-button-fields {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
</style>
