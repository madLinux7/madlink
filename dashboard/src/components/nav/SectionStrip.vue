<script setup lang="ts">
import { nextTick, useTemplateRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { usePageNavItems } from '@/composables/usePageNavItems'
import type { Section } from '@/types'

const props = defineProps<{ section: Section }>()

const { t } = useI18n()
const { items, navigate } = usePageNavItems()
const strip = useTemplateRef<HTMLElement>('strip')

watch(
  () => props.section,
  async () => {
    await nextTick()
    strip.value
      ?.querySelector('[aria-current="page"]')
      ?.scrollIntoView({ block: 'nearest', inline: 'nearest' })
  },
  { immediate: true },
)
</script>

<template>
  <nav
    ref="strip"
    class="section-strip"
    :aria-label="t('nav.sections')"
  >
    <button
      v-for="item in items"
      :key="item.id"
      type="button"
      class="section-strip__item"
      :aria-current="section === item.id ? 'page' : undefined"
      @click="navigate(item.id)"
    >
      {{ t(item.label) }}
    </button>
  </nav>
</template>

<style scoped>
.section-strip {
  display: flex;
  flex: 0 0 44px;
  gap: 4px;
  padding-inline: 8px;
  overflow-x: auto;
  scrollbar-width: none;
  background: var(--card);
  border-bottom: 1px solid var(--panel-border);
  margin-bottom: var(--inner-space-small);
}

.section-strip::-webkit-scrollbar {
  display: none;
}

.section-strip__item {
  flex: 0 0 auto;
  min-height: 44px;
  padding: 0 12px;
  background: none;
  border: none;
  color: var(--muted-foreground);
  font-family: var(--font-sans);
  font-size: 14px;
  font-weight: 600;
  white-space: nowrap;
  cursor: pointer;
  transition: color var(--transition);
}

.section-strip__item:hover,
.section-strip__item[aria-current='page'] {
  color: var(--foreground);
}

.section-strip__item[aria-current='page'] {
  box-shadow: inset 0 -2px var(--sidebar-primary);
}

.section-strip__item:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: -2px;
}
</style>
