<script setup lang="ts">
import { useI18n } from 'vue-i18n'
const page = defineModel<number>({ required: true })
defineProps<{ pages: number; label: string }>()
const { t } = useI18n()
</script>
<template>
  <nav
    class="pagination"
    :class="{ 'has-status': $slots.status }"
    :aria-label="t('marketplace.pagination', { name: label })"
  >
    <div class="pagination-controls">
      <button
        type="button"
        :disabled="page === 1"
        @click="page--"
      >
        {{ t('marketplace.previous') }}
      </button>
      <div class="page-numbers">
        <button
          v-for="number in pages"
          :key="number"
          type="button"
          :aria-current="page === number ? 'page' : undefined"
          :aria-label="t('marketplace.page', { page: number })"
          @click="page = number"
        >
          {{ number }}
        </button>
      </div>
      <button
        type="button"
        :disabled="page === pages"
        @click="page++"
      >
        {{ t('marketplace.next') }}
      </button>
    </div>
    <p
      v-if="$slots.status"
      class="pagination-status"
    >
      <slot name="status" />
    </p>
  </nav>
</template>
<style scoped>
.pagination {
  display: grid;
  gap: 0.857143rem;
  margin-top: 1.428571rem;
}
.pagination-controls {
  display: flex;
  min-width: 0;
  justify-content: center;
  align-items: center;
  gap: 0.428571rem;
}
.pagination-status {
  margin: 0;
  text-align: center;
  font-size: 0.928571rem;
  color: var(--muted-foreground);
}
@media (min-width: 1024px) {
  .pagination.has-status {
    grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
    align-items: center;
  }
  .has-status .pagination-controls {
    grid-column: 2;
  }
  .pagination-status {
    grid-column: 3;
    text-align: right;
  }
}
.page-numbers {
  display: flex;
  gap: 0.285714rem;
  overflow-x: auto;
  padding: 0.285714rem;
}
.pagination button {
  flex-shrink: 0;
  min-height: 3.143rem;
  min-width: 3.143rem;
  padding: 0.428571rem 0.714286rem;
  border: 1px solid var(--border);
  border-radius: 0.571429rem;
  color: var(--secondary-foreground);
  background: var(--secondary);
  cursor: pointer;
  font-size: 0.928571rem;
}
.pagination button[aria-current] {
  color: var(--primary-foreground);
  background: var(--primary);
  border-color: var(--primary);
}
.pagination button:disabled {
  opacity: 0.45;
  cursor: default;
}
.pagination button:hover:not(:disabled):not([aria-current]) {
  background: var(--surface-hover);
}
.pagination button:focus-visible {
  outline: 2px solid var(--ring);
  box-shadow: 0 0 0 1px var(--foreground);
  outline-offset: 2px;
}
</style>
