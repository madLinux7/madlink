import { computed, type Component } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { PhChartPolar, PhHeart, PhLink, PhScales, PhUser } from '@phosphor-icons/vue'
import { Monitor } from '@lucide/vue'
import { useAuthStore } from '@/stores/auth'
import { usePageStore } from '@/stores/page'
import type { Section } from '@/types'

export type PageSection = Extract<
  Section,
  'profile' | 'theme' | 'links' | 'support' | 'legal' | 'analytics'
>

export interface PageNavItem {
  id: PageSection
  label: string
  icon: Component
}

const pageNavItems: PageNavItem[] = [
  { id: 'profile', label: 'nav.profile', icon: PhUser },
  { id: 'theme', label: 'nav.design', icon: Monitor },
  { id: 'links', label: 'nav.links', icon: PhLink },
  { id: 'support', label: 'nav.support', icon: PhHeart },
  { id: 'legal', label: 'nav.legal', icon: PhScales },
  { id: 'analytics', label: 'nav.analytics', icon: PhChartPolar },
]

const sectionToUrl: Record<PageSection, string> = {
  profile: 'profile',
  theme: 'design',
  links: 'links',
  support: 'support',
  legal: 'legal',
  analytics: 'analytics',
}

export function usePageNavItems() {
  const auth = useAuthStore()
  const pageStore = usePageStore()
  const router = useRouter()
  const route = useRoute()

  const items = computed(() => {
    const permissions = pageStore.page?.permissions
    if (!permissions) return pageNavItems

    return pageNavItems.filter((item) => {
      if (item.id === 'theme') return permissions.design.read || permissions.media.read
      if (item.id === 'legal') return Boolean(auth.user?.navigation.legal)
      if (item.id === 'analytics') return permissions.analytics.read
      return permissions[item.id].read || (item.id !== 'support' && permissions.media.read)
    })
  })

  function navigate(id: PageSection) {
    let slug = (route.params.slug as string | undefined) || pageStore.page?.slug

    if (!slug && auth.user?.last_visited_page_id) {
      const lastPage = pageStore.pages.find((p) => p.id === auth.user?.last_visited_page_id)
      if (lastPage) slug = lastPage.slug
    }

    if (!slug) {
      slug = pageStore.pages[0]?.slug
    }

    if (!slug) {
      router.push({ name: 'dashboard-root' })
      return
    }
    router.push({ name: 'dashboard', params: { slug, section: sectionToUrl[id] } })
  }

  return { items, navigate }
}
