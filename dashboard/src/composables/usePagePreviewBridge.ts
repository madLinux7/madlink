import { nextTick, onMounted, onUnmounted, ref, watch, type Ref } from 'vue'
import { renderPagePreview, type PreviewRenderPayload } from '@/api/page'
import { PAGE_CSS, usePageDraftStore } from '@/stores/pageDraft'
import { useThemeStore } from '@/stores/theme'

type BridgeMessage = {
  type?: string
  pageId?: string
  generation?: number
  linkKey?: string
}

const PAGE_CSS_FIELD = 'page.custom_css'
const LINK_CSS_FIELD = /^link_delta\.(patches|creates)\.(\d+)\.custom_css$/

/** Draft CSS keys when every rejected field of a render request is a CSS field, otherwise null. */
function rejectedCssKeys(error: unknown, snapshot: PreviewRenderPayload): string[] | null {
  const response = (error as { response?: { status?: number; data?: { errors?: unknown } } })
    .response
  const errors = response?.data?.errors
  if (response?.status !== 422 || !errors || typeof errors !== 'object') return null
  const keys: string[] = []
  for (const field of Object.keys(errors)) {
    if (field === PAGE_CSS_FIELD) {
      keys.push(PAGE_CSS)
      continue
    }
    const match = LINK_CSS_FIELD.exec(field)
    const index = Number(match?.[2])
    const key =
      match?.[1] === 'patches'
        ? snapshot.link_delta?.patches?.[index]?.id
        : snapshot.link_delta?.creates?.[index]?.client_key
    if (!match || !key) return null
    keys.push(key)
  }
  return keys.length ? keys : null
}

export function usePagePreviewBridge(
  frame: Ref<HTMLIFrameElement | null>,
  onLinkClick: (key: string) => void,
  onAvatarClick: () => void,
) {
  const draftStore = usePageDraftStore()
  const themeStore = useThemeStore()
  const isPreviewRefreshing = ref(false)
  let port: MessagePort | null = null
  let controller: AbortController | null = null
  let timer: ReturnType<typeof setTimeout> | null = null
  let requestId = 0
  let ready = false
  let disposed = false

  function invalidate(): number {
    controller?.abort()
    if (timer) clearTimeout(timer)
    timer = null
    return ++requestId
  }

  async function reconcile(id: number): Promise<void> {
    await nextTick()
    const page = draftStore.page
    const snapshot = draftStore.preview
    if (
      disposed ||
      id !== requestId ||
      !page ||
      !snapshot ||
      !port ||
      !ready ||
      !draftStore.isPreviewable
    ) {
      if (id === requestId) isPreviewRefreshing.value = false
      return
    }
    const activeController = new AbortController()
    controller = activeController
    let delivered = false
    try {
      const rendered = await renderPagePreview(page.slug, snapshot, activeController.signal)
      if (
        disposed ||
        activeController.signal.aborted ||
        id !== requestId ||
        rendered.revision !== draftStore.revision ||
        !port
      )
        return
      port.postMessage({
        type: 'madlink-preview-render',
        pageId: page.id,
        revision: rendered.revision,
        generation: id,
        html: rendered.html,
      })
      delivered = true
      draftStore.setInvalidCss([])
    } catch (error: unknown) {
      if (activeController.signal.aborted || disposed || id !== requestId) return
      if ((error as { name?: string }).name === 'CanceledError') return
      const response = (
        error as { response?: { status?: number; data?: { errors?: Record<string, unknown> } } }
      ).response
      const isSupportRejected =
        response?.status === 422 &&
        draftStore.markRejectedSupport(
          Object.keys(response.data?.errors ?? {}),
          snapshot.page?.support_links ?? undefined,
        )
      const cssKeys = rejectedCssKeys(error, snapshot)
      if (cssKeys) return draftStore.setInvalidCss(cssKeys)
      // Without a verdict on the CSS, a stale mark would keep Save disabled; a save re-marks it.
      draftStore.setInvalidCss([])
      if (isSupportRejected) return
      port?.postMessage({
        type: 'madlink-preview-error',
        pageId: page.id,
        revision: snapshot.revision,
      })
    } finally {
      if (id === requestId && !delivered) isPreviewRefreshing.value = false
    }
  }

  function sendSnapshot(immediate = false): void {
    const id = invalidate()
    const snapshot = draftStore.preview
    const pageId = draftStore.page?.id
    if (!snapshot || !pageId || !port || !ready) return
    // This also cancels an in-frame asset preparation for an obsolete draft.
    port.postMessage({
      type: 'madlink-preview-patch',
      pageId,
      revision: snapshot.revision,
      theme: draftStore.page?.theme,
      text: {
        title: draftStore.page?.title,
        bio: draftStore.page?.bio ?? '',
        links: snapshot.links?.map((link) => ({
          key: link.id ?? link.client_key,
          title: link.title,
        })),
      },
    })
    if (immediate || draftStore.immediatePreviewRevision === snapshot.revision) {
      void reconcile(id)
    } else {
      timer = setTimeout(() => {
        timer = null
        void reconcile(id)
      }, 150)
    }
  }

  function connectFrame(): void {
    const target = frame.value?.contentWindow
    const pageId = draftStore.page?.id
    if (!target || !pageId) return
    invalidate()
    port?.close()
    ready = false
    const channel = new MessageChannel()
    port = channel.port1
    port.onmessage = async (event: MessageEvent<BridgeMessage>) => {
      const message = event.data
      if (disposed || message?.pageId !== draftStore.page?.id) return
      if (message.type === 'madlink-preview-link-click') {
        const key = message.linkKey
        if (
          typeof key === 'string' &&
          draftStore.links.some((link) => (link.id ?? link.client_key) === key) &&
          !draftStore.pendingDeleteKeys.includes(key)
        )
          onLinkClick(key)
      } else if (message.type === 'madlink-preview-avatar-click') {
        onAvatarClick()
      } else if (message.type === 'madlink-preview-ready') {
        ready = true
        sendSnapshot(true)
      } else if (message.type === 'madlink-theme-changed') {
        invalidate()
        try {
          await themeStore.fetch(true)
        } catch {
          // Rendering can still recover; refreshing metadata never replaces the draft.
        } finally {
          if (!disposed && message.pageId === draftStore.page?.id) sendSnapshot(true)
        }
      } else if (
        (message.type === 'madlink-preview-mounted' || message.type === 'madlink-preview-failed') &&
        message.generation === requestId
      ) {
        isPreviewRefreshing.value = false
      }
    }
    port.start()
    target.postMessage({ type: 'madlink-preview-connect', pageId }, location.origin, [
      channel.port2,
    ])
  }

  function handleFrameMessage(event: MessageEvent<BridgeMessage>): void {
    if (event.origin !== location.origin || event.source !== frame.value?.contentWindow) return
    if (
      event.data?.type !== 'madlink-preview-frame-ready' ||
      event.data.pageId !== draftStore.page?.id
    )
      return
    connectFrame()
  }

  watch(
    () => draftStore.revision,
    () => sendSnapshot(),
  )
  watch(
    () => themeStore.themes.find((theme) => theme.slug === draftStore.page?.theme)?.theme_version,
    (revision, previous) => {
      if (!revision || !previous || revision === previous) return
      isPreviewRefreshing.value = true
      sendSnapshot(true)
    },
  )
  watch(
    () => draftStore.themePreviewRequest,
    () => {
      isPreviewRefreshing.value = true
    },
  )
  onMounted(() => {
    draftStore.setPreviewBridgeConnected(true)
    window.addEventListener('message', handleFrameMessage)
  })
  onUnmounted(() => {
    draftStore.setPreviewBridgeConnected(false)
    disposed = true
    invalidate()
    window.removeEventListener('message', handleFrameMessage)
    port?.close()
    port = null
  })

  return { isPreviewRefreshing }
}
