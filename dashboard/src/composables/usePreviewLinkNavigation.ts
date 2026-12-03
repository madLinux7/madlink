import { ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { usePageStore } from '@/stores/page'
import { usePageDraftStore } from '@/stores/pageDraft'

export type PreviewLinkActivation = { key: string; sequence: number }

export function usePreviewLinkNavigation() {
  const router = useRouter()
  const pageStore = usePageStore()
  const draft = usePageDraftStore()
  const activation = ref<PreviewLinkActivation | null>(null)
  let sequence = 0

  function clearActivation(consumedSequence: number): void {
    if (activation.value?.sequence === consumedSequence) activation.value = null
  }

  watch(
    () => draft.page?.id,
    () => {
      sequence += 1
      activation.value = null
    },
  )

  async function openLink(key: string): Promise<void> {
    const page = draft.page
    if (!page || !pageStore.page?.permissions.links.write) return
    const request = ++sequence
    activation.value = null
    const exists = () =>
      draft.links.some((link) => (link.id ?? link.client_key) === key) &&
      !draft.pendingDeleteKeys.includes(key)
    if (!exists()) return

    const route = router.currentRoute.value
    if (
      route.name !== 'dashboard' ||
      route.params.slug !== page.slug ||
      route.params.section !== 'links'
    ) {
      const failure = await router.push({
        name: 'dashboard',
        params: { slug: page.slug, section: 'links' },
      })
      if (failure) return
    }
    if (request !== sequence || draft.page?.id !== page.id || !exists()) return
    activation.value = { key, sequence: request }
  }

  return { activation, openLink, clearActivation }
}
