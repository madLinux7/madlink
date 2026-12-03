<script setup lang="ts">
import { PopoverRoot, PopoverTrigger, PopoverPortal, PopoverContent } from 'reka-ui'
import { PhInfo } from '@phosphor-icons/vue'
import { useI18n } from 'vue-i18n'
import type { MediaUsage } from '@/api/media'
defineProps<{ usages: MediaUsage[] }>()
const { t } = useI18n()
</script>
<template>
  <PopoverRoot>
    <PopoverTrigger
      class="btn btn-secondary"
      :aria-label="t('media.usages')"
      ><PhInfo :size="16" />{{ t('media.usages') }}</PopoverTrigger
    >
    <PopoverPortal>
      <Transition name="collapse">
        <PopoverContent
          class="media-usages"
          :side-offset="6"
          :collision-padding="16"
        >
          <h3>{{ t('media.usages') }}</h3>
          <p v-if="!usages.length">{{ t('media.no_usages') }}</p>
          <ol
            v-else
            class="numbered-list"
          >
            <li
              v-for="(usage, index) in usages"
              :key="`${usage.page_id}-${usage.link_id}-${usage.kind}-${index}`"
            >
              <strong>{{ usage.title || usage.slug }}</strong> · {{ t(`media.kind.${usage.kind}`) }}
              <div class="media-usages__links">
                <a
                  v-if="usage.editor_url"
                  :href="usage.editor_url"
                  >{{ t('media.editor') }}</a
                >
                <a
                  v-if="usage.is_published && usage.public_url"
                  :href="usage.public_url"
                  target="_blank"
                  rel="noopener noreferrer"
                  >{{ t('media.public') }}</a
                >
                <span v-if="!usage.is_published">{{ t('media.unpublished') }}</span>
              </div>
            </li>
          </ol>
        </PopoverContent>
      </Transition>
    </PopoverPortal>
  </PopoverRoot>
</template>
<style scoped>
:global(.media-usages) {
  z-index: 250;
  width: min(360px, calc(100vw - 32px));
  max-height: min(60vh, 480px);
  overflow-y: auto;
  padding: 16px;
  background: var(--popover);
  color: var(--popover-foreground);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  box-shadow: var(--shadow-md);
  overflow-wrap: anywhere;
}
.media-usages__links {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  font-size: 12px;
}
.media-usages__links a:hover {
  text-decoration: underline;
}
</style>
