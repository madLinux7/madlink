import { computed, shallowRef, watch, onScopeDispose } from 'vue'
import { isAxiosError } from 'axios'
import { useI18n } from 'vue-i18n'
import { getMedia, getMediaSummary, previewMediaDeletion, deleteMedia } from '@/api/media'
import type {
  MediaCategory,
  MediaItem,
  MediaPagination,
  MediaSummary,
  MediaDeletionPreview,
} from '@/api/media'
import { useMediaSearch } from './useMediaSearch'
import { usePageStore } from '@/stores/page'
import { usePageDraftStore } from '@/stores/pageDraft'

export function useMediaExplorer() {
  const { t } = useI18n()
  const { query, search, pending: searchPending, searchRevision } = useMediaSearch()
  const category = shallowRef<MediaCategory>('all')
  const page = shallowRef(1)
  const items = shallowRef<MediaItem[]>([])
  const pagination = shallowRef<MediaPagination>({ current_page: 1, last_page: 1, total: 0 })
  const summary = shallowRef<MediaSummary | null>(null)
  const selected = shallowRef<string[]>([])
  const loading = shallowRef(false)
  const loadError = shallowRef(false)
  const busy = shallowRef(false)
  const preview = shallowRef<MediaDeletionPreview | null>(null)
  const previewItem = shallowRef<MediaItem | null>(null)
  const successOpen = shallowRef(false)
  const errorOpen = shallowRef(false)
  const errorMessage = shallowRef('')
  let controller: AbortController | undefined
  let alive = true
  onScopeDispose(() => {
    alive = false
    controller?.abort()
  })
  function showError(key: string) {
    errorMessage.value = t(key)
    errorOpen.value = true
  }
  async function load() {
    controller?.abort()
    if (searchPending.value) return
    const request = new AbortController()
    controller = request
    loading.value = true
    loadError.value = false
    selected.value = []
    previewItem.value = null
    try {
      const [gallery, storage] = await Promise.all([
        getMedia(category.value, page.value, request.signal, search.value),
        getMediaSummary(request.signal),
      ])
      if (request.signal.aborted || !alive) return
      items.value = gallery.items
      pagination.value = gallery.pagination
      summary.value = storage
      if (page.value > gallery.pagination.last_page)
        page.value = Math.max(1, gallery.pagination.last_page)
    } catch {
      if (!request.signal.aborted && alive) loadError.value = true
    } finally {
      if (!request.signal.aborted && alive) loading.value = false
    }
  }
  watch(
    query,
    () => {
      controller?.abort()
      selected.value = []
      previewItem.value = null
    },
    { flush: 'sync' },
  )
  watch(
    searchRevision,
    () => {
      page.value = 1
    },
    { flush: 'sync' },
  )
  watch([category, page, searchRevision], load, { immediate: true })
  function changeCategory(value: MediaCategory) {
    category.value = value
    page.value = 1
    selected.value = []
  }
  function changePage(value: number) {
    page.value = value
    selected.value = []
  }
  function toggle(id: string) {
    if (
      busy.value ||
      loading.value ||
      searchPending.value ||
      !items.value.some((item) => item.id === id && item.can_delete && !item.draft_reserved)
    )
      return
    selected.value = selected.value.includes(id)
      ? selected.value.filter((value) => value !== id)
      : [...selected.value, id]
  }
  const selectable = computed(() =>
    items.value.filter((item) => item.can_delete && !item.draft_reserved),
  )
  const allSelected = computed(
    () =>
      selectable.value.length > 0 &&
      selectable.value.every((item) => selected.value.includes(item.id)),
  )
  function toggleAll() {
    selected.value = allSelected.value ? [] : selectable.value.map((item) => item.id)
  }
  async function requestDeletion(unused = false) {
    if (busy.value || loading.value || searchPending.value || (!unused && !selected.value.length))
      return
    busy.value = true
    previewItem.value = null
    errorOpen.value = false
    try {
      const snapshot = await previewMediaDeletion(unused ? undefined : selected.value)
      if (alive) preview.value = snapshot
    } catch {
      if (alive) showError('media.preview_failed')
    } finally {
      if (alive) busy.value = false
    }
  }
  function closeDeletion() {
    if (!busy.value) preview.value = null
  }
  async function confirmDeletion() {
    const snapshot = preview.value
    if (!snapshot?.items.length || busy.value) return
    // A library action must never overwrite an unsaved editor draft.
    if (usePageDraftStore().isDirty) {
      showError('media.dirty')
      return
    }
    busy.value = true
    errorOpen.value = false
    successOpen.value = false
    try {
      const result = await deleteMedia(snapshot)
      if (!alive) return
      preview.value = null
      selected.value = []
      successOpen.value = true
      if (result.pending.length) showError('media.pending_failure')
      const pageStore = usePageStore()
      const affected = snapshot.items.flatMap((item) => item.pages)
      if (pageStore.page && affected.some((item) => item.id === pageStore.page?.id)) {
        const slug = pageStore.page.slug
        pageStore.clearCleanEditor()
        try {
          await pageStore.fetch(slug)
        } catch {
          showError('media.editor_refresh_failed')
        }
      }
      await load()
      if (loadError.value) showError('media.refresh_failed')
    } catch (error: unknown) {
      if (!alive) return
      preview.value = null
      showError(
        isAxiosError(error) && error.response?.status === 409
          ? 'media.conflict'
          : 'media.delete_failed',
      )
      await load()
    } finally {
      if (alive) busy.value = false
    }
  }
  return {
    query,
    search,
    category,
    page,
    items,
    pagination,
    summary,
    selected,
    loading: computed(() => loading.value || searchPending.value),
    loadError,
    busy,
    preview,
    previewItem,
    successOpen,
    errorOpen,
    errorMessage,
    allSelected,
    selectable,
    load,
    changeCategory,
    changePage,
    toggle,
    toggleAll,
    requestDeletion,
    closeDeletion,
    confirmDeletion,
  }
}
