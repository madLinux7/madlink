<script setup lang="ts">
import { PhVideoCamera } from '@phosphor-icons/vue'
import './mediaRefresh.css'
import noMediaImage from '@/assets/no_media.webp'

import { useI18n } from 'vue-i18n'
import MediaUsagePopover from './MediaUsagePopover.vue'
import type { MediaItem, MediaPagination } from '@/api/media'
import { bytesToHumanReadable } from '@/utils/bytesToHumanReadable'
defineProps<{
  emptyMessage?: string
  items: MediaItem[]
  selected: string[]
  pagination: MediaPagination
  loading: boolean
  error: boolean
  busy: boolean
  allSelected: boolean
  selectableCount: number
}>()
const emit = defineEmits<{
  toggle: [id: string]
  toggleAll: []
  preview: [item: MediaItem]
  page: [page: number]
  retry: []
  delete: []
}>()
const { t, locale, n } = useI18n()
</script>
<template>
  <div
    class="media-gallery media-refresh"
    :class="{ 'media-refresh--loading': loading }"
    :aria-busy="loading"
  >
    <div class="media-gallery__bulk">
      <label
        ><input
          type="checkbox"
          :checked="allSelected"
          :disabled="loading || busy || !selectableCount"
          @change="emit('toggleAll')"
        />
        {{ t('media.select_page') }}</label
      >
      <span>{{ t('media.selected', { count: n(selected.length) }) }}</span>
      <button
        class="btn btn-danger"
        :disabled="loading || busy || !selected.length"
        @click="emit('delete')"
      >
        {{ t('media.delete_selected') }}
      </button>
    </div>
    <div
      v-if="error"
      key="error"
      role="alert"
    >
      {{ t('media.load_failed') }}
      <button
        class="btn btn-secondary"
        @click="emit('retry')"
      >
        {{ t('media.retry') }}
      </button>
    </div>
    <div
      v-else-if="!items.length && !loading"
      key="empty"
      class="media-gallery__empty"
    >
      <img
        :src="noMediaImage"
        alt=""
        width="240"
        height="240"
      />
      <p>{{ emptyMessage ?? t('media.empty') }}</p>
    </div>
    <ul
      v-else-if="items.length"
      key="items"
      class="media-gallery__grid"
    >
      <li
        v-for="item in items"
        :key="item.id"
        class="media-gallery__tile"
      >
        <button
          class="media-gallery__preview"
          :disabled="loading || busy"
          :aria-label="t('media.preview_file', { name: item.display_name })"
          @click="emit('preview', item)"
        >
          <PhVideoCamera
            v-if="item.mime_type.startsWith('video/')"
            :size="48"
            aria-hidden="true"
          />
          <img
            v-else
            :src="item.url"
            :alt="item.display_name"
            loading="lazy"
          />
        </button>
        <div class="media-gallery__details">
          <label class="media-gallery__name"
            ><input
              type="checkbox"
              :checked="selected.includes(item.id)"
              :disabled="loading || busy || !item.can_delete || item.draft_reserved"
              @change="emit('toggle', item.id)"
            />
            <span>{{ item.display_name }}</span></label
          >
          <span>{{ bytesToHumanReadable(item.bytes, locale) }}</span>
          <Transition name="collapse"
            ><span
              v-if="item.draft_reserved"
              class="media-gallery__status"
              >{{ t('media.draft_reserved') }}</span
            ><span
              v-else-if="!item.can_delete"
              class="media-gallery__status"
              >{{ t('media.no_delete_permission') }}</span
            ></Transition
          >
          <MediaUsagePopover :usages="item.usages" />
        </div>
      </li>
    </ul>
    <slot name="footer-actions" />
    <nav
      class="media-gallery__pagination"
      :aria-label="t('media.pagination')"
    >
      <button
        class="btn btn-secondary"
        :disabled="loading || busy || pagination.current_page <= 1"
        @click="emit('page', pagination.current_page - 1)"
      >
        {{ t('media.previous') }}
      </button>
      <span>{{
        t('media.page', {
          page: n(pagination.current_page),
          pages: n(pagination.last_page),
          total: n(pagination.total),
        })
      }}</span>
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
.media-gallery {
  display: grid;
  gap: 16px;
  min-width: 0;
}
.media-gallery__bulk,
.media-gallery__pagination {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
}
.media-gallery__bulk label {
  display: flex;
  align-items: center;
  gap: 8px;
}
.media-gallery input[type='checkbox'] {
  width: 16px;
  height: 16px;
  min-height: 16px;
  padding: 0;
  flex-shrink: 0;
  accent-color: var(--primary);
}
.media-gallery__empty {
  display: grid;
  justify-items: center;
  gap: 16px;
  padding: 24px 0;
  text-align: center;
}
.media-gallery__empty img {
  max-width: 100%;
  height: auto;
}
.media-gallery__empty p {
  margin: 0;
}
.media-gallery__grid {
  list-style: none;
  padding: 0;
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(210px, 100%), 1fr));
  gap: 16px;
}
.media-gallery__tile {
  min-width: 0;
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  overflow: hidden;
  background: var(--card);
}
.media-gallery__preview {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 100%;
  height: 160px;
  background: var(--muted);
  cursor: pointer;
}
.media-gallery__preview img {
  width: 100%;
  height: 100%;
  object-fit: contain;
}
.media-gallery__details {
  display: grid;
  gap: 8px;
  padding: 12px;
  font-size: 13px;
}
.media-gallery__name {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  overflow-wrap: anywhere;
}
.media-gallery__name input {
  flex-shrink: 0;
}
.media-gallery__status {
  color: var(--muted-foreground);
  font-size: 12px;
}
.media-gallery__pagination {
  font-size: 13px;
}
</style>
