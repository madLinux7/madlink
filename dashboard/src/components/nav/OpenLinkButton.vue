<script setup lang="ts">
import { PhArrowSquareOut } from '@phosphor-icons/vue'

import { useI18n } from 'vue-i18n'

const { t } = useI18n()

defineProps<{
  url: string
}>()
</script>

<template>
  <a
    :href="url"
    target="_blank"
    rel="noopener"
    class="open-link-button"
    :title="t('nav.open_page')"
    :aria-label="t('nav.open_page')"
  >
    <PhArrowSquareOut
      :size="16"
      aria-hidden="true"
    />
  </a>
</template>

<style scoped>
.open-link-button {
  z-index: 0;
  width: 25px;
  height: 25px;
  display: grid;
  place-items: center;
  overflow: hidden;
  color: var(--muted-foreground);
  background: var(--secondary);
  border: 1px solid var(--border);
  border-radius: 999px;
  flex-shrink: 0;
  transition:
    color var(--transition),
    background var(--transition),
    border-color var(--transition);
}

.open-link-button:hover {
  color: var(--foreground);
  background: var(--surface-hover);
  border-color: var(--ring);
}

.open-link-button:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 2px;
}
</style>
