import { computed, onBeforeUnmount, ref, type Ref } from 'vue'
import { resolveLinkMetadata } from '@/api/page'
import type { DraftLink } from '@/types'
import { URL_REGEX } from '@/utils/urls'

export function useLinkMetadataWizard(
  form: Ref<Partial<DraftLink>>,
  pageSlug: () => string | undefined,
  isActive: () => boolean,
  canWriteMedia: () => boolean,
) {
  const loading = ref(false)
  const resolved = ref(false)
  let timer: ReturnType<typeof setTimeout> | null = null
  let revision = 0
  let controller: AbortController | null = null
  let snapshot: Pick<Partial<DraftLink>, 'title' | 'thumbnail_url' | 'thumbnail_asset_key'> | null =
    null

  const hasValidUrl = computed(() => URL_REGEX.test(form.value.url ?? ''))

  function cancel(): void {
    revision += 1
    if (timer) clearTimeout(timer)
    timer = null
    controller?.abort()
    controller = null
    loading.value = false
    if (snapshot) form.value = { ...form.value, ...snapshot }
    snapshot = null
  }

  function schedule(immediate = false): void {
    cancel()
    resolved.value = false
    const slug = pageSlug()
    if (!isActive() || !hasValidUrl.value || !slug) return
    const url = form.value.url!
    const requestRevision = ++revision
    const resolveMetadata = async () => {
      timer = null
      snapshot = {
        title: form.value.title,
        thumbnail_url: form.value.thumbnail_url,
        thumbnail_asset_key: form.value.thumbnail_asset_key,
      }
      controller = new AbortController()
      loading.value = true
      try {
        const result = await resolveLinkMetadata(slug, url, controller.signal)
        if (requestRevision !== revision || form.value.url !== url || !isActive()) return
        // Any thumbnail key, null included, needs media write and would otherwise reject the whole save.
        form.value = {
          ...form.value,
          title: result.title ?? '',
          ...(canWriteMedia()
            ? {
                thumbnail_url: result.thumbnail?.url ?? null,
                thumbnail_asset_key: result.thumbnail?.asset_key ?? null,
                thumbnail_position: result.thumbnail
                  ? (form.value.thumbnail_position ?? 'left')
                  : form.value.thumbnail_position,
              }
            : {}),
        }
        resolved.value = true
        snapshot = null
      } catch {
        if (requestRevision !== revision) return
        form.value = {
          ...form.value,
          title: '',
          ...(canWriteMedia() ? { thumbnail_url: null, thumbnail_asset_key: null } : {}),
        }
        resolved.value = true
        snapshot = null
      } finally {
        if (requestRevision === revision) {
          loading.value = false
          controller = null
        }
      }
    }
    if (immediate) {
      void resolveMetadata()
      return
    }
    timer = setTimeout(() => void resolveMetadata(), 777)
  }

  onBeforeUnmount(cancel)

  return { loading, resolved, hasValidUrl, cancel, schedule }
}
