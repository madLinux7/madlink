<script setup lang="ts">
import type { StagedMedia } from '@/api/media'
import type { Link } from '@/types'
import ThumbnailUploader from './ThumbnailUploader.vue'

defineProps<{ link: Partial<Link> }>()
const emit = defineEmits<{
  update: [data: Partial<Link>]
  selectThumbnail: [media: StagedMedia]
  deleteThumbnail: []
}>()
</script>

<template>
  <div class="link-tile-fields">
    <ThumbnailUploader
      :thumbnail-url="link.thumbnail_url"
      @selected="(media) => emit('selectThumbnail', media)"
      @delete="emit('deleteThumbnail')"
    />
  </div>
</template>

<style scoped>
.link-tile-fields {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
</style>
