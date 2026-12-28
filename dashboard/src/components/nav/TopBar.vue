<script setup lang="ts">
import MadlinkSwitch from '@/components/ui/MadlinkSwitch.vue'
import { PhArrowCircleLeft, PhCaretDown, PhMagnifyingGlass } from '@phosphor-icons/vue'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { usePageStore } from '@/stores/page'
import { useAuthStore } from '@/stores/auth'
import { usePageDraftStore } from '@/stores/pageDraft'
import { useLegalStore } from '@/stores/legal'
import type { Section } from '@/types'
import { DialogRoot, DialogTrigger } from 'reka-ui'
import LegalCompletenessNotice from '@/components/legal/LegalCompletenessNotice.vue'
import PageSwitcher from './PageSwitcher.vue'
import SuccessToast from '@/components/ui/SuccessToast.vue'
import { Menu } from '@lucide/vue'
import PagePublishStateIndicator from '@/components/profile/PagePublishStateIndicator.vue'

const props = defineProps<{
  section: Section
  mode?: 'page' | 'global'
  mobileNavOpen?: boolean
}>()

const emit = defineEmits<{
  preview: []
  toggleMobileNav: [trigger: HTMLButtonElement]
}>()

const { t, locale } = useI18n()
const deleteSuccessOpen = ref(false)
const pageStore = usePageStore()
const draftStore = usePageDraftStore()
const legalStore = useLegalStore()
const auth = useAuthStore()
const router = useRouter()

const infrastructureNotices = computed(() => {
  const documents = [...legalStore.legals, ...Object.values(legalStore.pageAssignment ?? {})]
  return Object.entries({
    imprint: 'legal.imprint_title',
    privacy_policy: 'legal.privacy_title',
    terms_of_service: 'legal.terms_title',
    cancellation_policy: 'legal.cancellation_title',
  }).flatMap(([type, label]) => {
    const legal = documents.find(
      (document) =>
        document.type === type &&
        draftStore.legalIds.includes(document.id) &&
        document.infrastructure_review?.required,
    )
    if (!legal) return []
    const date = legal.infrastructure_review?.changed_at
      ? new Date(legal.infrastructure_review.changed_at).toLocaleDateString(locale.value)
      : ''
    return [`${t(label)}: ${t('legal.infrastructure_review', { date })}`]
  })
})

const pageTitle = computed(() => draftStore.page?.title ?? pageStore.page?.title ?? '')
const globalTitle = computed(() => {
  const titleKeys: Partial<Record<Section, string>> = {
    'global-settings': 'global_settings.title',
    'user-settings': 'nav.user',
    'api-tokens': 'api_tokens.title',
    media: 'media.title',
    'about-and-licenses': 'nav.about_and_licenses',
    'account-management': 'nav.account_management',
    employee: 'sharing.employees',
    invite: 'sharing.invite',
    invites: 'invitations.title',
    'all-invites': 'nav.all_invites',
    'security-audit': 'nav.security_audit',
    'legal-imprint': 'nav.legal_imprint',
    'legal-infrastructure': 'infrastructure.title',
    'legal-privacy': 'nav.legal_privacy',
    'legal-terms': 'nav.legal_terms',
    'legal-cancellation': 'nav.legal_cancellation',
  }

  return t(titleKeys[props.section] ?? 'nav.settings')
})

const willBePublished = computed({
  get: () => draftStore.page?.is_published ?? false,
  set: (val: boolean) => draftStore.patchPage({ is_published: val }),
})

function goBackToEditor() {
  let slug = pageStore.page?.slug
  if (!slug && auth.user?.last_visited_page_id) {
    const lastPage = pageStore.pages.find((p) => p.id === auth.user?.last_visited_page_id)
    if (lastPage) slug = lastPage.slug
  }
  if (!slug) slug = pageStore.pages[0]?.slug
  if (!slug) {
    router.push({ name: 'dashboard-root' })
    return
  }
  router.push({ name: 'dashboard', params: { slug, section: 'profile' } })
}

const dialogOpen = ref(false)

function toggleMobileNav(event: MouseEvent): void {
  if (event.currentTarget instanceof HTMLButtonElement) {
    emit('toggleMobileNav', event.currentTarget)
  }
}
</script>

<template>
  <SuccessToast
    v-model:open="deleteSuccessOpen"
    :msg="t('page_switcher.deleted')"
  />
  <div
    class="topbar"
    :class="{ 'topbar--page': mode !== 'global' }"
  >
    <div class="topbar__left">
      <button
        type="button"
        class="topbar__hamburger"
        @click="toggleMobileNav"
        :title="t('nav.navigation')"
        :aria-label="t('nav.navigation')"
        :aria-expanded="mobileNavOpen ?? false"
        aria-controls="mobile-navigation"
        aria-haspopup="dialog"
      >
        <Menu
          :size="20"
          aria-hidden="true"
        />
      </button>

      <Transition
        name="topbar-slide"
        mode="out-in"
      >
        <div
          v-if="mode === 'global'"
          class="topbar__left-content"
        >
          <button
            v-if="auth.user?.navigation.pages && pageStore.pages.length"
            class="topbar__back-btn"
            @click="goBackToEditor"
            :title="t('common.cancel')"
          >
            <PhArrowCircleLeft
              weight="duotone"
              :size="20"
            />
          </button>

          <span class="topbar__title">{{ globalTitle }}</span>

          <DialogRoot
            v-if="!pageStore.pages.length && auth.user?.permissions.create_page"
            v-model:open="dialogOpen"
          >
            <DialogTrigger class="btn btn-primary topbar__create">
              {{ t('page_switcher.create_title') }}
            </DialogTrigger>
            <PageSwitcher
              :open="dialogOpen"
              @close="dialogOpen = false"
              @deleted="deleteSuccessOpen = true"
            />
          </DialogRoot>
        </div>

        <div
          v-else
          class="topbar__left-content topbar__left-content--page"
        >
          <DialogRoot v-model:open="dialogOpen">
            <DialogTrigger class="topbar__title-trigger">
              <span class="topbar__title">{{ pageTitle }}</span>
              <PhCaretDown :size="20" />
            </DialogTrigger>

            <PageSwitcher
              :open="dialogOpen"
              @close="dialogOpen = false"
              @deleted="deleteSuccessOpen = true"
            />
          </DialogRoot>
          <div
            v-if="willBePublished || infrastructureNotices.length"
            class="topbar__notice"
          >
            <LegalCompletenessNotice
              truncate
              compact
              :key="`${pageStore.page?.id}-${section}`"
              :warnings="willBePublished ? (pageStore.page?.legal_warnings ?? []) : []"
              :infrastructure-notices="infrastructureNotices"
              :to="
                pageStore.page
                  ? { name: 'dashboard', params: { slug: pageStore.page.slug, section: 'legal' } }
                  : undefined
              "
            />
          </div>
        </div>
      </Transition>
    </div>

    <div class="topbar__right">
      <Transition
        name="topbar-slide"
        mode="out-in"
      >
        <button
          v-if="mode !== 'global' && pageStore.page?.permissions.preview"
          class="topbar__fab btn btn-primary"
          :class="{ 'topbar__fab--lifted': draftStore.isDirty }"
          @click="emit('preview')"
        >
          <PhMagnifyingGlass
            :size="16"
            aria-hidden="true"
          />
          {{ t('nav.preview') }}
        </button>
      </Transition>

      <div
        v-if="mode !== 'global'"
        class="topbar__publish"
      >
        <MadlinkSwitch
          id="publish-switch"
          v-model="willBePublished"
          success
          :disabled="pageStore.saving || !pageStore.page?.permissions.profile.write"
        />

        <label
          for="publish-switch"
          class="topbar__publish-label"
          :class="pageStore.page?.is_published && willBePublished ? 'text-success' : ''"
        >
          {{ willBePublished ? t('profile.published') : t('profile.draft') }}
        </label>

        <PagePublishStateIndicator :published="pageStore.page?.is_published ?? false" />
      </div>
    </div>
  </div>
</template>

<style scoped>
.topbar {
  min-height: var(--topbar-height);
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 8px 16px;
  background: var(--card);
  border: 1px solid var(--panel-border);
  box-shadow: var(--shadow-sm);
  flex-shrink: 0;
  gap: 12px;
  margin-bottom: var(--inner-space);
  border-radius: var(--radius-md);
  position: relative;
  overflow: hidden;
}

.topbar__left {
  display: flex;
  min-width: 0;
  align-items: center;
  gap: 16px;
  overflow: hidden;
}

.topbar__left-content {
  display: flex;
  min-width: 0;
  align-items: center;
  gap: 8px;
}

.topbar__left-content--page {
  flex: 1;
}

.topbar__left-content--page:has(.topbar__notice:not(:empty)) .topbar__title-trigger {
  max-width: 50%;
  flex-shrink: 0;
}

.topbar__create,
.topbar__hamburger {
  flex-shrink: 0;
}

.topbar__hamburger {
  display: none;
  background: none;
  border: none;
  color: var(--foreground);
  padding: 4px;
  cursor: pointer;
  border-radius: var(--radius-sm);
  transition: background var(--transition-smooth);
}

.topbar__hamburger:hover {
  background: var(--muted);
}

.topbar__back-btn {
  background: none;
  border: none;
  color: var(--foreground);
  padding: 4px;
  cursor: pointer;
  border-radius: var(--radius-sm);
  display: flex;
  align-items: center;
  justify-content: center;
  transition: background var(--transition-smooth);
}

.topbar__back-btn:hover {
  background: var(--muted);
}

.topbar__publish {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-shrink: 0;
}

.topbar__publish-label {
  font-family: var(--font-sans);
  font-size: 14px;
  font-weight: 600;
  color: var(--muted-foreground);
  cursor: pointer;
}

.topbar__title-trigger {
  min-width: 0;
  max-width: 100%;
  display: flex;
  align-items: center;
  gap: 6px;
  background: none;
  border: none;
  padding: 4px 8px;
  border-radius: var(--radius-sm);
  cursor: pointer;
  color: var(--foreground);
  transition: background var(--transition-smooth);
}

.topbar__title-trigger:hover {
  background: var(--muted);
}

.topbar__title {
  font-size: 14px;
  font-weight: 600;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.topbar__right {
  display: flex;
  align-items: center;
  gap: 12px;
  flex-shrink: 0;
}

.topbar__notice {
  min-width: 0;
}

.topbar__notice:empty {
  display: none;
}

@media (min-width: 1024px) {
  .topbar__fab {
    display: none;
  }
}
@media (max-width: 768px) {
  .topbar {
    border-radius: 0 var(--radius-md) var(--radius-md) 0;
    border-left: none;
    border-right: none;
  }
}

@media (max-width: 567px) {
  .topbar {
    padding: 4px 12px;
    gap: 4px;
    margin-bottom: var(--inner-space-small);
    border-radius: 0;
  }

  .topbar--page {
    margin-bottom: 0;
  }

  .topbar__hamburger,
  .topbar__back-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 44px;
    height: 44px;
  }

  .topbar__title-trigger,
  .topbar__create {
    min-height: 44px;
  }

  .topbar__fab {
    position: fixed;
    right: 18px;
    bottom: 20px;
    /* Below the mobile nav drawer (40/50) and the preview sheet. */
    z-index: 30;
    min-height: 48px;
    padding: 0 20px;
    border-radius: 999px;
    box-shadow: var(--shadow-lg);
    font-size: 15px;
    transition:
      bottom var(--transition-smooth),
      background var(--transition);
  }

  /* Sits above the save buttons (bottom 18px, 56px tall) while there are unsaved changes. */
  .topbar__fab--lifted {
    bottom: 86px;
  }

  .topbar__title-trigger svg {
    flex-shrink: 0;
  }

  .topbar__right {
    flex: 0 0 auto;
  }

  .topbar__right:empty {
    display: none;
  }

  .topbar__left {
    flex: 1 1 0;
    gap: 4px;
    overflow: visible;
  }

  .topbar__left-content {
    gap: 4px;
  }
}

.topbar-slide-enter-active,
.topbar-slide-leave-active {
  transition:
    opacity var(--transition-smooth),
    transform var(--transition-smooth);
}
.topbar-slide-enter-from {
  opacity: 0;
  transform: translateX(-15px);
}
.topbar-slide-leave-to {
  opacity: 0;
  transform: translateX(15px);
}
</style>
