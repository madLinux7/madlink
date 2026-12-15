import { onUnmounted, ref, watch, type ComponentPublicInstance, type ShallowRef } from 'vue'
import { useRouter } from 'vue-router'
import { usePageStore } from '@/stores/page'
import { usePageDraftStore } from '@/stores/pageDraft'
import { useThemeStore } from '@/stores/theme'
import type { Page } from '@/types'

export type PreviewLinkActivation = { key: string; sequence: number }
export type PreviewAvatarTarget = 'avatar-settings' | 'profile-image'

// Module state: the layout sets it, and the target card reads it in whichever editor mounts it.
const avatarActivation = ref<{ target: PreviewAvatarTarget; sequence: number } | null>(null)

export function usePreviewLinkNavigation() {
  const router = useRouter()
  const pageStore = usePageStore()
  const draft = usePageDraftStore()
  const themeStore = useThemeStore()
  const activation = ref<PreviewLinkActivation | null>(null)
  let sequence = 0

  function clearActivation(consumedSequence: number): void {
    if (activation.value?.sequence === consumedSequence) activation.value = null
  }

  function invalidate(): void {
    sequence += 1
    activation.value = null
    avatarActivation.value = null
  }

  watch(() => draft.page?.id, invalidate)
  // The route leaves a page before the next one has loaded, while the old editor is still mounted.
  watch(
    () => router.currentRoute.value.params.slug,
    (slug) => {
      if (slug !== draft.page?.slug) invalidate()
    },
  )

  /** Resolves to false when the section could not be opened. */
  async function showSection(page: Page, section: 'links' | 'design' | 'profile'): Promise<boolean> {
    const route = router.currentRoute.value
    if (route.name === 'dashboard') {
      // Another page is loading: opening a section of the page still shown would undo the switch.
      if (route.params.slug !== page.slug) return false
      if (route.params.section === section) return true
    }
    return !(await router.push({ name: 'dashboard', params: { slug: page.slug, section } }))
  }

  async function openLink(key: string): Promise<void> {
    const page = draft.page
    if (!page || !pageStore.page?.permissions.links.write) return
    const request = ++sequence
    activation.value = null
    avatarActivation.value = null
    const exists = () =>
      draft.links.some((link) => (link.id ?? link.client_key) === key) &&
      !draft.pendingDeleteKeys.includes(key)
    if (!exists()) return

    if (!(await showSection(page, 'links'))) return
    if (request !== sequence || draft.page?.id !== page.id || !exists()) return
    activation.value = { key, sequence: request }
  }

  async function openAvatar(): Promise<void> {
    const page = draft.page
    const permissions = pageStore.page?.permissions
    if (!page || !permissions) return
    const request = ++sequence
    activation.value = null
    avatarActivation.value = null

    // The avatar settings exist only in a theme that offers them and only for design readers; the
    // profile image card is mounted in the Profile section for profile and for media readers.
    const hasAvatarSettings =
      permissions.design.read &&
      themeStore.themes.find((theme) => theme.slug === page.theme)?.avatar_customizable === true
    if (!hasAvatarSettings && !permissions.profile.read && !permissions.media.read) return

    if (!(await showSection(page, hasAvatarSettings ? 'design' : 'profile'))) return
    if (request !== sequence || draft.page?.id !== page.id) return
    avatarActivation.value = {
      target: hasAvatarSettings ? 'avatar-settings' : 'profile-image',
      sequence: request,
    }
  }

  return { activation, openLink, openAvatar, clearActivation }
}

/** Makes a card the place an avatar click in the preview leads to. */
export function usePreviewAvatarTarget(
  target: PreviewAvatarTarget,
  card: Readonly<ShallowRef<ComponentPublicInstance | null>>,
): void {
  let highlight: Animation | undefined

  watch(
    // Reading the card makes an activation that is set before the card mounts fire once it has.
    () =>
      card.value && avatarActivation.value?.target === target
        ? avatarActivation.value.sequence
        : undefined,
    (sequence) => {
      const element: HTMLElement | null = card.value?.$el ?? null
      if (sequence === undefined || !element) return
      avatarActivation.value = null
      const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches
      // A read-only card has no enabled control and keeps the focus where it was.
      element
        .querySelector<HTMLElement>(':is(button, input, select, textarea):not(:disabled)')
        ?.focus({ preventScroll: true })
      // The heading row, so that a card taller than the editor still shows its top.
      const heading = element.firstElementChild ?? element
      heading.scrollIntoView({
        behavior: reducedMotion ? 'instant' : 'smooth',
        block: 'center',
      })
      highlight?.cancel()
      const accent = getComputedStyle(element).getPropertyValue('--primary').trim()
      highlight = element.animate(
        [
          { boxShadow: `inset 0 0 0 2px ${accent}` },
          { boxShadow: `inset 0 0 0 2px ${accent}`, offset: reducedMotion ? 1 : 0.2 },
          { boxShadow: 'inset 0 0 0 2px transparent' },
        ],
        {
          duration: reducedMotion ? 600 : 300,
          easing: reducedMotion ? 'steps(1, end)' : 'ease-out',
        },
      )
    },
    { flush: 'post' },
  )

  onUnmounted(() => highlight?.cancel())
}
