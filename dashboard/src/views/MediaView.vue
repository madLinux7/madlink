<script setup lang="ts">
import { PhImages } from '@phosphor-icons/vue'

import { useI18n } from 'vue-i18n'
import PageHeading from '@/components/ui/PageHeading.vue'
import MediaExplorer from '@/components/media/MediaExplorer.vue'
const { t } = useI18n()
</script>
<template>
  <div class="media-view v-stack">
    <PageHeading
      :icon="PhImages"
      :eyebrow="t('nav.user')"
      :title="t('media.title')"
      :description="t('media.description')"
    />
    <MediaExplorer />
  </div>
</template>
<style scoped>
.media-view {
  width: 100%;
  max-width: 1100px;
  margin-inline: auto;
  min-width: 0;
}
</style>
