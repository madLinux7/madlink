<script setup lang="ts">
import {
  PhImages,
  PhKey,
  PhHandshake,
  PhSignOut,
  PhUsers,
  PhCaretDown,
  PhGlobeSimple,
} from '@phosphor-icons/vue'
import { PhScales, PhUser, PhDatabase } from '@phosphor-icons/vue'
import { useMediaAccess } from '@/composables/useMediaAccess'
import DashboardBrand from '@/components/ui/DashboardBrand.vue'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import { useRoute, useRouter } from 'vue-router'
import { computed, ref, watch, type Component } from 'vue'
import { AccordionContent, AccordionItem, AccordionRoot, AccordionTrigger } from 'reka-ui'
import {
  Cog,
  FileCheck2,
  Section as SectionIcon,
  ShieldKeyhole,
  TicketX,
  Waypoints,
  IdCardLanyard,
  UserRoundPlus,
  UserRoundArrowLeft,
  ShieldHalf,
} from '@lucide/vue'
import { PhInfo } from '@phosphor-icons/vue'
import type { Section } from '@/types'
import { usePageNavItems, type PageSection } from '@/composables/usePageNavItems'
import AppearanceMenu from '@/components/ui/AppearanceMenu.vue'

const props = defineProps<{
  section: Section
  mode?: 'page' | 'global'
}>()
const emit = defineEmits<{ (e: 'navigated'): void }>()
const { t } = useI18n()
const auth = useAuthStore()
const router = useRouter()
const route = useRoute()
const { canReadMedia } = useMediaAccess()

async function handleLogout() {
  try {
    await auth.logout()
  } finally {
    window.location.replace(router.resolve({ name: 'login' }).href)
  }
}

const globalNavItems: { id: Section; label: string; icon: Component }[] = [
  { id: 'legal-imprint', label: 'nav.legal_imprint', icon: SectionIcon },
  { id: 'legal-privacy', label: 'nav.legal_privacy', icon: ShieldKeyhole },
  { id: 'legal-terms', label: 'nav.legal_terms', icon: PhHandshake },
  { id: 'legal-cancellation', label: 'nav.legal_cancellation', icon: TicketX },
]

const visibleGlobalNavItems = computed(() => [
  ...(auth.user?.navigation.legal ? globalNavItems : []),
  ...(auth.user?.navigation.infrastructure
    ? [
        {
          id: 'legal-infrastructure' as Section,
          label: 'infrastructure.title',
          icon: PhDatabase,
        },
      ]
    : []),
])

const pageNav = usePageNavItems()

const activeNavItems = computed(() =>
  props.mode === 'global' ? visibleGlobalNavItems.value : pageNav.items.value,
)

function goToSettings() {
  emit('navigated')
  router.push({ name: 'settings-user' })
}

function navigate(id: Section) {
  emit('navigated')

  if (props.mode === 'global') {
    const routeNames: Partial<Record<Section, string>> = {
      'legal-infrastructure': 'settings-legal-infrastructure',
      'legal-imprint': 'settings-legal-imprint',
      'legal-privacy': 'settings-legal-privacy',
      'legal-terms': 'settings-legal-terms',
      'legal-cancellation': 'settings-legal-cancellation',
    }
    router.push({ name: routeNames[id] ?? 'settings-legal-imprint' })
    return
  }

  pageNav.navigate(id as PageSection)
}

function goToAboutAndLicenses(): void {
  router.push({ name: 'settings-about-and-licenses' })
  emit('navigated')
}

const settingsGroups = computed(() => [
  ...(auth.user?.navigation.sharing
    ? [
        {
          id: 'sharing',
          label: 'sharing.title',
          icon: Waypoints,
          items: [
            {
              id: 'employee',
              label: 'sharing.employees',
              icon: IdCardLanyard,
              route: 'settings-employee',
            },
            {
              id: 'invite',
              label: 'sharing.invite',
              icon: UserRoundPlus,
              route: 'settings-invite',
            },
            {
              id: 'invites',
              label: 'invitations.title',
              icon: UserRoundArrowLeft,
              route: 'settings-invites',
            },
          ],
        },
      ]
    : []),
  ...(auth.user?.role === 'superadmin'
    ? [
        {
          id: 'administration',
          label: 'nav.administration',
          icon: ShieldHalf,
          items: [
            {
              id: 'global-settings',
              label: 'global_settings.title',
              icon: PhGlobeSimple,
              route: 'settings-global',
            },
            {
              id: 'account-management',
              label: 'nav.account_management',
              icon: PhUsers,
              route: 'settings-account-management',
            },
            {
              id: 'page-assignment',
              label: 'ownership.title',
              icon: Waypoints,
              route: 'settings-page-assignment',
            },
            {
              id: 'all-invites',
              label: 'nav.all_invites',
              icon: UserRoundArrowLeft,
              route: 'settings-all-invites',
            },
            {
              id: 'security-audit',
              label: 'nav.audit',
              icon: FileCheck2,
              route: 'settings-security-audit',
            },
          ],
        },
      ]
    : []),
  ...(auth.user?.navigation.legal || auth.user?.navigation.infrastructure
    ? [
        {
          id: 'legal',
          label: 'nav.legal',
          icon: PhScales,
          items: visibleGlobalNavItems.value.map((item) => ({
            ...item,
            route: `settings-${item.id}`,
          })),
        },
      ]
    : []),
])
const openGroups = ref<string[]>([])
watch(
  () => route.name,
  () => {
    const group = settingsGroups.value.find((group) =>
      group.items.some((item) => item.route === route.name),
    )
    if (group && !openGroups.value.includes(group.id))
      openGroups.value = [...openGroups.value, group.id]
  },
  { immediate: true },
)
function navigateSettings(name: string): void {
  void router.push({ name })
  emit('navigated')
}
</script>

<template>
  <div class="side-nav-content">
    <div class="side-nav__brand">
      <DashboardBrand variant="mark" />
    </div>

    <div class="side-nav__items">
      <Transition
        name="accordion-list"
        mode="out-in"
      >
        <div
          v-if="props.mode !== 'global'"
          :key="props.mode || 'page'"
          class="side-nav__items-container"
        >
          <button
            v-for="item in activeNavItems"
            :key="item.id"
            class="side-nav__item"
            :class="{ 'side-nav__item--active': props.section === item.id }"
            :title="t(item.label)"
            @click="navigate(item.id)"
          >
            <div class="side-nav__item__content">
              <component
                :is="item.icon"
                :size="20"
              />
              <span class="side-nav__item__label">
                {{ t(item.label) }}
              </span>
            </div>
          </button>
        </div>
        <div
          v-else
          class="side-nav__items-container side-nav__settings"
        >
          <button
            class="side-nav__item"
            :class="{ 'side-nav__item--active': props.section === 'user-settings' }"
            @click="router.push({ name: 'settings-user' })"
          >
            <div class="side-nav__item__content">
              <PhUser :size="20" />
              <span class="side-nav__item__label">{{ t('nav.user') }}</span>
            </div>
          </button>
          <button
            class="side-nav__item"
            type="button"
            :class="{ 'side-nav__item--active': props.section === 'api-tokens' }"
            :aria-current="props.section === 'api-tokens' ? 'page' : undefined"
            :title="t('api_tokens.title')"
            :aria-label="t('api_tokens.title')"
            @click="navigateSettings('settings-api-tokens')"
          >
            <div class="side-nav__item__content">
              <PhKey
                :size="20"
                aria-hidden="true"
              />
              <span class="side-nav__item__label">{{ t('api_tokens.title') }}</span>
            </div>
          </button>
          <Transition name="collapse">
            <button
              v-if="canReadMedia"
              class="side-nav__item"
              :class="{ 'side-nav__item--active': props.section === 'media' }"
              :title="t('media.title')"
              :aria-label="t('media.title')"
              @click="navigateSettings('settings-media')"
            >
              <div class="side-nav__item__content">
                <PhImages :size="20" /><span class="side-nav__item__label">{{
                  t('media.title')
                }}</span>
              </div>
            </button>
          </Transition>
          <AccordionRoot
            v-model="openGroups"
            type="multiple"
            class="settings-accordion"
          >
            <AccordionItem
              v-for="group in settingsGroups"
              :key="group.id"
              :value="group.id"
            >
              <AccordionTrigger
                class="side-nav__item settings-accordion__trigger"
                :aria-label="t(group.label)"
                :title="t(group.label)"
              >
                <div class="side-nav__item__content">
                  <component
                    :is="group.icon"
                    :size="20"
                  />
                  <span class="side-nav__item__label">{{ t(group.label) }}</span>
                  <PhCaretDown
                    class="settings-accordion__chevron"
                    :size="16"
                    aria-hidden="true"
                  />
                </div>
              </AccordionTrigger>
              <Transition name="collapse">
                <AccordionContent class="settings-accordion__content">
                  <button
                    v-for="item in group.items"
                    :key="item.id"
                    class="settings-accordion__link"
                    :class="{ 'settings-accordion__link--active': props.section === item.id }"
                    :title="t(item.label)"
                    :aria-label="t(item.label)"
                    @click="navigateSettings(item.route)"
                  >
                    <component
                      :is="item.icon"
                      :size="18"
                      aria-hidden="true"
                    />
                    <span class="settings-accordion__label">{{ t(item.label) }}</span>
                  </button>
                </AccordionContent>
              </Transition>
            </AccordionItem>
          </AccordionRoot>

          <button
            class="side-nav__item"
            :class="{ 'side-nav__item--active': props.section === 'about-and-licenses' }"
            :title="t('nav.about_and_licenses')"
            :aria-label="t('nav.about_and_licenses')"
            @click="goToAboutAndLicenses"
          >
            <div class="side-nav__item__content">
              <PhInfo :size="20" />
              <span class="side-nav__item__label">{{ t('nav.about_and_licenses') }}</span>
            </div>
          </button>
        </div>
      </Transition>
    </div>

    <div class="side-nav__bottom">
      <AppearanceMenu show-label />
      <button
        class="side-nav__item side-nav__item--settings"
        :class="{ 'side-nav__item--active': props.mode === 'global' }"
        :title="t('nav.settings')"
        @click="goToSettings"
      >
        <div class="side-nav__item__content">
          <Cog :size="20" />
          <span class="side-nav__item__label">{{ t('nav.settings') }}</span>
        </div>
      </button>
      <button
        class="side-nav__item"
        :title="t('auth.logout')"
        @click="handleLogout"
      >
        <div class="side-nav__item__content">
          <PhSignOut :size="20" />
          <span class="side-nav__item__label">{{ t('auth.logout') }}</span>
        </div>
      </button>
    </div>
  </div>
</template>

<style scoped>
.side-nav-content {
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 8px 0;
  height: 100%;
  width: var(--nav-width-desktop);
  color: var(--sidebar-foreground);
}

.side-nav__brand {
  width: 40px;
  height: 40px;
  display: flex;
  align-items: center;
  justify-content: center;
  margin: 8px 0;
}

.side-nav__items {
  flex: 1;
  width: 100%;
  padding: 8px;
  overflow-y: auto;
  overflow-x: hidden;
}

.side-nav__items-container {
  display: flex;
  flex-direction: column;
  gap: 4px;
  width: 100%;
}

.side-nav__bottom {
  padding: 8px 8px 0;
  width: 100%;
  border-top: 1px solid var(--sidebar-border);
}

.side-nav__item {
  width: 100%;
  height: 40px;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: var(--radius-sm);
  color: var(--muted-foreground);
  transition:
    color var(--transition),
    background var(--transition);
  position: relative;
}

.settings-accordion {
  width: 100%;
}

.settings-accordion__trigger {
  border: 0;
}

.settings-accordion__chevron {
  margin-left: auto;
  flex-shrink: 0;
  transition: transform var(--transition);
}
.settings-accordion__trigger[data-state='open'] .settings-accordion__chevron {
  transform: rotate(180deg);
}
.settings-accordion__trigger .side-nav__item__content {
  align-items: center;
}
.settings-accordion__content {
  overflow: hidden;
}

.settings-accordion__content[data-state='open'] {
  animation: accordion-open 160ms ease-out;
}

.settings-accordion__content[data-state='closed'] {
  animation: accordion-close 160ms ease-out;
}

.settings-accordion__link {
  display: flex;
  align-items: center;
  gap: 8px;
  width: 100%;
  padding: 7px 8px 7px 24px;
  text-align: left;
  color: var(--muted-foreground);
  font-size: 12px;
  border-radius: var(--radius-sm);
}

.settings-accordion__link svg {
  flex: 0 0 18px;
}

.settings-accordion__link--active,
.settings-accordion__link:hover {
  color: var(--sidebar-primary);
  background: var(--sidebar-accent);
}

@keyframes accordion-open {
  from {
    height: 0;
    opacity: 0;
  }
  to {
    height: var(--reka-accordion-content-height);
    opacity: 1;
  }
}

@keyframes accordion-close {
  from {
    height: var(--reka-accordion-content-height);
    opacity: 1;
  }
  to {
    height: 0;
    opacity: 0;
  }
}

.side-nav__item__content {
  display: flex;
  flex-direction: row;
  justify-content: start;
  gap: 8px;
  width: 100%;
  padding: 0 8px 0 8px;
}

.side-nav__item:hover {
  color: var(--sidebar-accent-foreground);
  background: var(--sidebar-accent);
}

.side-nav__item--active {
  color: var(--sidebar-primary);
  background: var(--sidebar-accent);
  font-weight: 600;
}

.side-nav__item--active::before {
  content: '';
  position: absolute;
  left: -8px;
  top: 50%;
  transform: translateY(-50%);
  width: 3px;
  height: 20px;
  background: var(--sidebar-primary);
  border-radius: 0 3px 3px 0;
}

.side-nav__bottom :deep(.appearance-trigger) {
  color: var(--muted-foreground);
}

.side-nav__bottom :deep(.appearance-trigger:hover),
.side-nav__bottom :deep(.appearance-trigger[data-state='open']) {
  color: var(--sidebar-accent-foreground);
  background: var(--sidebar-accent);
}

@media (min-width: 568px) and (max-width: 768px) {
  .side-nav-content {
    width: var(--nav-width-mobile);
  }
  .side-nav__item__label {
    display: none;
  }

  .settings-accordion__trigger .side-nav__item__content {
    gap: 2px;
    padding-inline: 2px;
  }

  .settings-accordion__chevron {
    width: 12px;
    height: 12px;
  }

  .settings-accordion__link {
    justify-content: center;
    padding: 7px 0;
  }

  .settings-accordion__label {
    display: none;
  }

  .side-nav__bottom :deep(.appearance-trigger__label) {
    display: none;
  }
}

.accordion-list-enter-active,
.accordion-list-leave-active {
  transition:
    opacity var(--transition-smooth),
    transform var(--transition-smooth);
}
.accordion-list-enter-from,
.accordion-list-leave-to {
  opacity: 0;
  transform: translateY(-10px);
}
</style>
