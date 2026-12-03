<script setup lang="ts">
import { PhVideoCamera } from '@phosphor-icons/vue'
import './mediaRefresh.css'
import { useI18n } from 'vue-i18n'

import type { PickerMediaItem, MediaPagination } from '@/api/media'
defineProps<{
  emptyMessage?: string
  items: PickerMediaItem[]
  selected: PickerMediaItem | null
  pagination: MediaPagination
  loading: boolean
  failed: boolean
  busy: boolean
}>()
const emit = defineEmits<{ select: [item: PickerMediaItem]; page: [page: number] }>()
const { t, n } = useI18n()
</script>
<template>
  <div
    class="picker-gallery media-refresh"
    :class="{ 'media-refresh--loading': loading }"
    :aria-busy="loading"
  >
    <div
      v-if="failed && !loading"
      role="alert"
    >
      {{ t('media.load_failed') }}
      <button
        class="btn btn-secondary"
        @click="emit('page', pagination.current_page)"
      >
        {{ t('media.retry') }}
      </button>
    </div>
    <p v-else-if="!items.length && !loading">{{ emptyMessage ?? t('media.picker_empty') }}</p>
    <ul
      v-else-if="items.length"
      class="picker-gallery__grid"
    >
      <li
        v-for="item in items"
        :key="item.id"
      >
        <button
          class="picker-gallery__item"
          :class="{ 'is-selected': selected?.id === item.id }"
          :aria-pressed="selected?.id === item.id"
          :disabled="loading || busy"
          @click="emit('select', item)"
        >
          <PhVideoCamera
            v-if="item.mime_type.startsWith('video/')"
            :size="40"
            aria-hidden="true"
          />
          <img
            v-else
            :src="item.url"
            alt=""
            loading="lazy"
          />
          <span
            class="picker-gallery__name"
            :title="item.display_name"
            >{{ item.display_name }}</span
          >
          <small v-if="item.width && item.height">{{ item.width }} × {{ item.height }}</small>
        </button>
      </li>
    </ul>
    <p
      v-if="loading && !items.length"
      role="status"
    >
      {{ t('media.loading') }}
    </p>
    <nav
      v-if="pagination.last_page > 1"
      class="picker-gallery__pagination"
      :aria-label="t('media.pagination')"
    >
      <button
        class="btn btn-secondary"
        :disabled="loading || busy || pagination.current_page <= 1"
        @click="emit('page', pagination.current_page - 1)"
      >
        {{ t('media.previous') }}
      </button>
      <span>{{ n(pagination.current_page) }} / {{ n(pagination.last_page) }}</span>
      <button
        class="btn btn-secondary"
        :disabled="loading || busy || pagination.current_page >= pagination.last_page"
        @click="emit('page', pagination.current_page + 1)"
      >
        {{ t('media.next') }}
      </button>
    </nav>
  </div>
</template>
<style scoped>
.picker-gallery__grid {
  list-style: none;
  margin: 0;
  padding: 0;
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(130px, 1fr));
  gap: 12px;
}
.picker-gallery__item {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
  width: 100%;
  height: 180px;
  padding: 10px;
  border: 2px solid var(--border);
  border-radius: var(--radius-md);
  background: var(--card);
  cursor: pointer;
}
.picker-gallery__item.is-selected {
  border-color: var(--primary);
  background: var(--secondary);
}
.picker-gallery__item img {
  width: 100%;
  height: 100px;
  object-fit: contain;
  flex-shrink: 0;
}
.picker-gallery__item svg {
  height: 100px;
  flex-shrink: 0;
}
.picker-gallery__name {
  width: 100%;
  max-width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  flex-shrink: 0;
}
.picker-gallery__item small {
  font-size: 11px;
}
.picker-gallery__pagination {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 8px;
  margin-top: 16px;
}
</style>
