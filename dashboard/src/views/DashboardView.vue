<script setup lang="ts">
import { onMounted, ref, computed, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { usePageStore } from '@/stores/page'
import { useLinksStore } from '@/stores/links'
import { useThemeStore } from '@/stores/theme'
import { useLegalStore } from '@/stores/legal'
import { useAuthStore } from '@/stores/auth'
import MadlinkLoadingSpinner from '@/components/ui/MadlinkLoadingSpinner.vue'
import GlobalLayout from '@/components/layout/GlobalLayout.vue'
import type { Section } from '@/types'

const route = useRoute()
const router = useRouter()
const pageStore = usePageStore()
const linksStore = useLinksStore()
const themeStore = useThemeStore()
const legalStore = useLegalStore()
const authStore = useAuthStore()

const ready = ref(route.name === 'settings-about-and-licenses')
const fetchError = ref<string | null>(null)

const urlToSection: Record<string, Section> = {
  profile: 'profile',
  links: 'links',
  support: 'support',
  design: 'theme',
  analytics: 'analytics',
  legal: 'legal',
}

const activeMode = computed<'page' | 'global'>(() =>
  typeof route.name === 'string' && route.name.startsWith('settings-') ? 'global' : 'page',
)

const activeSection = computed<Section>(() => {
  if (activeMode.value === 'global') {
    if (route.name === 'settings-about-and-licenses') return 'about-and-licenses'
    if (route.name === 'settings-global') return 'global-settings'
    if (route.name === 'settings-media') return 'media'
    if (route.name === 'settings-user') return 'user-settings'
    if (route.name === 'settings-api-tokens') return 'api-tokens'
    if (route.name === 'settings-employee') return 'employee'
    if (route.name === 'settings-invite') return 'invite'
    if (route.name === 'settings-invites') return 'invites'
    if (route.name === 'settings-all-invites') return 'all-invites'
    if (route.name === 'settings-page-assignment') return 'page-assignment'
    if (route.name === 'settings-account-management') return 'account-management'
    if (route.name === 'settings-security-audit') return 'security-audit'

    const s = route.meta.legalSection as string
    if (s === 'legal-infrastructure') return 'legal-infrastructure'
    if (s === 'legal-imprint') return 'legal-imprint'
    if (s === 'legal-privacy') return 'legal-privacy'
    if (s === 'legal-terms') return 'legal-terms'
    if (s === 'legal-cancellation') return 'legal-cancellation'
    return 'profile'
  }
  return urlToSection[route.params.section as string] ?? 'profile'
})

async function loadData(slug: string | null, refreshPages = false) {
  try {
    if (refreshPages) {
      await pageStore.fetchAll()
    }
    const promises: Promise<unknown>[] = [themeStore.fetch()]
    if (authStore.user?.navigation.legal) {
      promises.push(legalStore.fetchAll())
    }
    if (slug) {
      await pageStore.fetch(slug)

      if (pageStore.page?.permissions.links.read) {
        promises.push(linksStore.fetch(slug))
      }
      if (authStore.user?.navigation.legal) {
        promises.push(legalStore.fetchPageAssignment(slug))
      }
    }
    await Promise.all(promises)

    if (slug && pageStore.page) {
      if (authStore.user?.global_legal_capabilities.edit) {
        await legalStore.fetchPageOptions(slug)
      }
      const permissionMap: Partial<Record<Section, boolean>> = {
        profile: pageStore.page.permissions.profile.read || pageStore.page.permissions.media.read,
        theme: pageStore.page.permissions.design.read || pageStore.page.permissions.media.read,
        links: pageStore.page.permissions.links.read || pageStore.page.permissions.media.read,
        support: pageStore.page.permissions.support.read,
        analytics: pageStore.page.permissions.analytics.read,
        legal: Boolean(authStore.user?.navigation.legal),
      }
      if (permissionMap[activeSection.value] === false) {
        const first = (
          [
            [
              'profile',
              pageStore.page.permissions.profile.read || pageStore.page.permissions.media.read,
            ],
            [
              'design',
              pageStore.page.permissions.design.read || pageStore.page.permissions.media.read,
            ],
            [
              'links',
              pageStore.page.permissions.links.read || pageStore.page.permissions.media.read,
            ],
            ['support', pageStore.page.permissions.support.read],
            ['analytics', pageStore.page.permissions.analytics.read],
            ['legal', Boolean(authStore.user?.navigation.legal)],
          ] as const
        ).find(([, allowed]) => allowed)

        if (first) {
          await router.replace({
            name: 'dashboard',
            params: { slug: pageStore.page.slug, section: first[0] },
          })
        }
      }
    }
    fetchError.value = null
  } catch {
    fetchError.value = 'Failed to load dashboard data.'
  }
}

async function openPreferredPageEditor(): Promise<void> {
  const lastPage = pageStore.pages.find((page) => page.id === authStore.user?.last_visited_page_id)
  const slug = lastPage?.slug ?? pageStore.pages[0]?.slug
  if (!slug) {
    await router.replace({ name: 'settings-user' })
    await loadData(null)
    ready.value = true
    return
  }

  await router.replace({ name: 'dashboard', params: { slug, section: 'profile' } })
}

watch(
  () => [route.name, route.params.slug] as const,
  async ([newName, newSlug], [oldName, oldSlug]) => {
    if (newName === oldName && newSlug === oldSlug) return

    if (newName === 'settings-about-and-licenses') return

    if (oldName === 'settings-about-and-licenses') {
      await loadData(typeof newSlug === 'string' ? newSlug : null, true)
      if (newName === 'dashboard-root' && route.name === newName && !fetchError.value) {
        await openPreferredPageEditor()
        return
      }
      ready.value = true
      return
    }

    if (newName === 'dashboard-root') {
      await openPreferredPageEditor()
      return
    }

    if (typeof newName === 'string' && newName.startsWith('settings-legal')) {
      if (
        oldName === 'settings-legal-infrastructure' ||
        typeof oldName !== 'string' ||
        !oldName.startsWith('settings-legal')
      ) {
        await loadData(null)
      }
    } else if (newSlug) {
      if (newSlug !== oldSlug) {
        await loadData(newSlug as string)
        ready.value = true
      }
    }
  },
)

onMounted(async () => {
  if (route.name === 'settings-about-and-licenses') return

  try {
    await pageStore.fetchAll()

    if (activeMode.value === 'global') {
      await loadData(null)
      ready.value = true
      return
    }

    if (route.name === 'dashboard-root' || !route.params.slug) {
      await openPreferredPageEditor()
      return
    }

    await loadData(route.params.slug as string)
    ready.value = true
  } catch {
    fetchError.value = 'Failed to load dashboard data.'
  }
})
</script>

<template>
  <div
    v-if="!ready && !fetchError"
    class="loading-screen"
  >
    <MadlinkLoadingSpinner />
  </div>
  <div
    v-else-if="fetchError"
    class="error-screen"
  >
    {{ fetchError }}
  </div>
  <GlobalLayout
    v-else
    :section="activeSection"
    :mode="activeMode"
  />
</template>

<style scoped>
.loading-screen,
.error-screen {
  min-height: 100vh;
  display: flex;
  align-items: center;
  justify-content: center;
  color: var(--muted-foreground);
  font-size: 14px;
  background: var(--background);
}
</style>
