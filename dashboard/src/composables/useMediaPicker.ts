import { computed, ref, watch, onBeforeUnmount, type Ref } from 'vue'
import { useMediaSearch } from './useMediaSearch'
import {
  getPageMedia,
  type PickerMediaItem,
  type MediaKind,
  type MediaPagination,
} from '@/api/media'

export function useMediaPicker(
  open: Ref<boolean>,
  slug: () => string | undefined,
  kind: () => MediaKind,
) {
  const { query, search, pending: searchPending, searchRevision } = useMediaSearch()
  const items = ref<PickerMediaItem[]>([])
  const selected = ref<PickerMediaItem | null>(null)
  const loading = ref(false)
  const failed = ref(false)
  const pagination = ref<MediaPagination>({ current_page: 1, last_page: 1, total: 0 })
  let controller: AbortController | null = null

  async function load(page = 1) {
    controller?.abort()
    if (searchPending.value) return
    const request = new AbortController()
    controller = request
    const pageSlug = slug()
    if (!pageSlug || !open.value) return
    loading.value = true
    failed.value = false
    selected.value = null
    try {
      const result = await getPageMedia(pageSlug, kind(), page, request.signal, search.value)
      if (request.signal.aborted) return
      items.value = result.items
      pagination.value = result.pagination
    } catch {
      if (!request.signal.aborted) failed.value = true
    } finally {
      if (controller === request) loading.value = false
    }
  }
  watch(
    query,
    () => {
      controller?.abort()
      selected.value = null
      failed.value = false
    },
    { flush: 'sync' },
  )
  watch(
    [open, slug, kind, searchRevision],
    ([isOpen, pageSlug, mediaKind], [, previousSlug, previousKind]) => {
      controller?.abort()
      selected.value = null
      if (!isOpen || pageSlug !== previousSlug || mediaKind !== previousKind) items.value = []
      if (isOpen) void load()
    },
  )
  onBeforeUnmount(() => controller?.abort())
  return {
    query,
    search,
    items,
    selected,
    loading: computed(() => loading.value || searchPending.value),
    failed,
    pagination,
    load,
  }
}
