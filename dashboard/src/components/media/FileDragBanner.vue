<script setup lang="ts">
import { PhUploadSimple } from '@phosphor-icons/vue'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { useFileDrag } from '@/composables/useFileDrag'
import { usePageStore } from '@/stores/page'

const { t } = useI18n()
const route = useRoute()
const pages = usePageStore()
const { isFileDragging, usableTargetCount, modalOpen } = useFileDrag()

const message = computed(() => {
  if (usableTargetCount.value > 0) return t('media.drag_hint')
  // A link's thumbnail field exists only while the link is open.
  return route.params.section === 'links' && pages.page?.permissions.media.write
    ? t('media.drag_open_link')
    : t('media.drag_no_field')
})
</script>

<template>
  <Transition name="file-drag-banner">
    <div
      v-if="isFileDragging && !modalOpen"
      class="file-drag-banner"
      :class="{ 'file-drag-banner--none': usableTargetCount === 0 }"
      role="status"
    >
      <PhUploadSimple
        :size="18"
        weight="bold"
        aria-hidden="true"
      />
      {{ message }}
    </div>
  </Transition>
</template>

<style scoped>
.file-drag-banner {
  position: fixed;
  top: 12px;
  left: 50%;
  /* Above the navigation and the preview sheet, below the dialog layers that start at 200. */
  z-index: 150;
  display: flex;
  align-items: center;
  gap: 8px;
  width: max-content;
  max-width: calc(100vw - 24px);
  padding: 8px 16px;
  font-size: 14px;
  font-weight: 600;
  color: var(--primary-foreground);
  background: var(--primary);
  border-radius: 999px;
  box-shadow: var(--shadow-lg);
  translate: -50% 0;
  pointer-events: none;
}

.file-drag-banner--none {
  color: var(--card-foreground);
  background: var(--card);
  border: 1px solid var(--border);
}

.file-drag-banner > svg {
  flex: none;
}

.file-drag-banner-enter-active,
.file-drag-banner-leave-active {
  transition:
    opacity 120ms ease,
    translate 120ms ease;
}

.file-drag-banner-enter-from,
.file-drag-banner-leave-to {
  opacity: 0;
  translate: -50% -8px;
}
</style>
