<script setup lang="ts">
import MadlinkSwitch from '@/components/ui/MadlinkSwitch.vue'
import { Smartphone } from '@lucide/vue'
import { Monitor } from '@lucide/vue'
import { computed, onMounted, onUnmounted, ref, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import SuccessToast from '@/components/ui/SuccessToast.vue'

import SplitPane from './SplitPane.vue'
import LivePreview from './LivePreview.vue'
import MobilePreviewSheet from './MobilePreviewSheet.vue'
import PreviewDeviceSelector from './PreviewDeviceSelector.vue'
import SideNav from '@/components/nav/SideNav.vue'
import TopBar from '@/components/nav/TopBar.vue'
import SectionStrip from '@/components/nav/SectionStrip.vue'
import ProfileEditor from '@/components/profile/ProfileEditor.vue'
import LinkList from '@/components/links/LinkList.vue'
import SupportEditor from '@/components/support/SupportEditor.vue'
import ThemeTab from '@/components/design/ThemeTab.vue'
import AnalyticsDashboard from '@/components/analytics/AnalyticsDashboard.vue'
import LegalPageAssignment from '@/components/legal/LegalPageAssignment.vue'
import LegalSection from '@/components/legal/LegalSection.vue'
import LegalInfrastructureView from '@/views/LegalInfrastructureView.vue'
import GlobalSettingsView from '@/views/GlobalSettingsView.vue'
import PageMediaEditor from '@/components/media/PageMediaEditor.vue'
import MediaView from '@/views/MediaView.vue'
import UserSettingsView from '@/views/UserSettingsView.vue'
import SharingView from '@/views/SharingView.vue'
import PageAssignmentView from '@/views/PageAssignmentView.vue'
import AccountManagementView from '@/views/AccountManagementView.vue'
import AboutAndLicensesPanel from '@/components/about/AboutAndLicensesPanel.vue'
import ApiTokensView from '@/views/ApiTokensView.vue'
import SecurityAuditView from '@/views/SecurityAuditView.vue'
import FabSaveActions from '@/components/ui/FabSaveActions.vue'
import PageContentConflictDialog from '@/components/ui/PageContentConflictDialog.vue'
import UnsavedChangesDialog from '@/components/ui/UnsavedChangesDialog.vue'
import { usePageStore } from '@/stores/page'
import { useAuthStore } from '@/stores/auth'
import type { PagePreviewDeviceId, PagePreviewMode, Section } from '@/types'
import {
  DEFAULT_PAGE_PREVIEW_DEVICE_ID,
  getPagePreviewDevice,
  isPagePreviewDeviceId,
} from '@/utils/previewDevices'
import OpenLinkButton from '@/components/nav/OpenLinkButton.vue'
import { usePageDraftStore } from '@/stores/pageDraft'
import { usePreviewLinkNavigation } from '@/composables/usePreviewLinkNavigation'

const PREVIEW_MODE_STORAGE_KEY = 'madlink_page_preview'
const PREVIEW_DEVICE_STORAGE_KEY = 'madlink_page_preview_device'

function getStoredPreviewMode(): PagePreviewMode {
  const storedMode = localStorage.getItem(PREVIEW_MODE_STORAGE_KEY)

  return storedMode === 'mobile' || storedMode === 'full' ? storedMode : 'full'
}

function getStoredPreviewDeviceId(): PagePreviewDeviceId {
  const storedDeviceId = localStorage.getItem(PREVIEW_DEVICE_STORAGE_KEY)

  return isPagePreviewDeviceId(storedDeviceId) ? storedDeviceId : DEFAULT_PAGE_PREVIEW_DEVICE_ID
}

const { t } = useI18n()
const router = useRouter()
const invitationSentToastOpen = ref(false)
async function onInvitationCreated(): Promise<void> {
  await router.push({ name: 'settings-invites' })
  invitationSentToastOpen.value = true
}

const props = defineProps<{ section: Section; mode: 'page' | 'global' }>()
const pageStore = usePageStore()
const pageDraftStore = usePageDraftStore()
const {
  activation: linkActivation,
  openLink: openPreviewLink,
  openAvatar: openPreviewAvatar,
  clearActivation,
} = usePreviewLinkNavigation()
const authStore = useAuthStore()
const showPreviewSheet = ref(false)
const previewMode = ref<PagePreviewMode>(getStoredPreviewMode())
const previewDeviceId = ref<PagePreviewDeviceId>(getStoredPreviewDeviceId())
const rightPaneSize = ref<{ width: number; height: number } | null>(null)

const isDesktop = ref(window.innerWidth >= 1024)
const isMobile = ref(window.innerWidth < 568)
const mobileNavOpen = ref(false)
const mobileNavTrigger = shallowRef<HTMLButtonElement | null>(null)

function toggleMobileNav(trigger: HTMLButtonElement): void {
  mobileNavTrigger.value = trigger
  mobileNavOpen.value = !mobileNavOpen.value
}

function updateViewportState() {
  isDesktop.value = window.innerWidth >= 1024
  isMobile.value = window.innerWidth < 568
}

watch(
  previewMode,
  (mode) => {
    localStorage.setItem(PREVIEW_MODE_STORAGE_KEY, mode)
  },
  { immediate: true },
)

watch(
  previewDeviceId,
  (deviceId) => {
    localStorage.setItem(PREVIEW_DEVICE_STORAGE_KEY, deviceId)
  },
  { immediate: true },
)

onMounted(() => {
  window.addEventListener('resize', updateViewportState)
  window.addEventListener('beforeunload', handleBeforeUnload)
})

onUnmounted(() => {
  window.removeEventListener('resize', updateViewportState)
  window.removeEventListener('beforeunload', handleBeforeUnload)
})

function handleBeforeUnload(event: BeforeUnloadEvent): void {
  if (!authStore.authenticated || !pageDraftStore.isDirty) return
  event.preventDefault()
  event.returnValue = ''
}

const canPreview = computed(() => pageStore.page?.permissions.preview ?? false)
const previewSrc = computed(() => pageStore.previewUrl)
const previewDevice = computed(() => getPagePreviewDevice(previewDeviceId.value))
const publicUrl = computed(() => pageStore.page?.public_url ?? '')
const showPublicPageLink = computed(() => Boolean(pageStore.page?.is_published && publicUrl.value))
const usesOwnSaveActions = computed(
  () =>
    props.section === 'global-settings' ||
    props.section === 'about-and-licenses' ||
    props.section === 'user-settings' ||
    props.section === 'api-tokens' ||
    props.section === 'media' ||
    props.section === 'account-management' ||
    props.section === 'page-assignment' ||
    ['employee', 'invite', 'invites', 'all-invites'].includes(props.section) ||
    props.section === 'security-audit',
)

const mediaFieldsOnly = computed(() => {
  const permissions = pageStore.page?.permissions
  if (props.mode !== 'page' || !permissions?.media.read) return false
  return (
    (props.section === 'profile' && !permissions.profile.write) ||
    (props.section === 'theme' && !permissions.design.read) ||
    (props.section === 'links' && !permissions.links.write)
  )
})

const isReadOnly = computed(() => {
  if (props.mode !== 'page' || !pageStore.page) return false
  const permissions = pageStore.page.permissions
  // Media read shows the current slot assignment; only media write may change it.
  if (mediaFieldsOnly.value) return !permissions.media.write

  return {
    profile: !permissions.profile.write,
    theme: false,
    links: !permissions.links.write,
    support: !permissions.support.write,
    analytics: false,
    legal: !authStore.user?.global_legal_capabilities.edit,
    'legal-config': true,
    'legal-infrastructure': true,
    'legal-imprint': true,
    'legal-privacy': true,
    'legal-terms': true,
    'legal-cancellation': true,
    'global-settings': true,
    'user-settings': true,
    'api-tokens': true,
    media: true,
    'account-management': true,
    'page-assignment': true,
    employee: true,
    invite: true,
    invites: true,
    'all-invites': true,
    'security-audit': true,
    'about-and-licenses': true,
  }[props.section]
})
</script>

<template>
  <div class="editor-layout">
    <SideNav
      :section="section"
      :mode="mode"
      :isMobile="isMobile"
      :return-focus="mobileNavTrigger"
      v-model:open="mobileNavOpen"
    />

    <div class="editor-main">
      <TopBar
        :section="section"
        :mode="mode"
        :mobile-nav-open="mobileNavOpen"
        @preview="showPreviewSheet = true"
        @toggleMobileNav="toggleMobileNav"
      />
      <SectionStrip
        v-if="isMobile && mode === 'page'"
        :section="section"
      />

      <div class="editor-body">
        <!-- Desktop: split pane -->
        <SplitPane
          v-if="isDesktop && mode === 'page' && canPreview"
          @right-resize="rightPaneSize = $event"
        >
          <template #left>
            <div class="editor-panel">
              <transition
                name="page-fade"
                mode="out-in"
                appear
              >
                <fieldset
                  :key="section"
                  :disabled="isReadOnly"
                  class="v-stack editor-fieldset"
                >
                  <div
                    v-if="isReadOnly"
                    class="read-only-indicator"
                  >
                    {{ t('common.read_only') }}
                  </div>
                  <PageMediaEditor
                    v-if="mediaFieldsOnly"
                    :section="section"
                  />
                  <ProfileEditor v-else-if="section === 'profile'" />
                  <LinkList
                    v-else-if="section === 'links'"
                    :activation="linkActivation"
                    @activated="clearActivation"
                  />
                  <SupportEditor v-else-if="section === 'support'" />
                  <ThemeTab v-else-if="section === 'theme'" />
                  <AnalyticsDashboard v-else-if="section === 'analytics'" />
                  <LegalPageAssignment v-else-if="section === 'legal'" />
                  <LegalInfrastructureView v-else-if="section === 'legal-infrastructure'" />
                  <LegalSection
                    v-else-if="section === 'legal-imprint'"
                    type="imprint"
                  />
                  <LegalSection
                    v-else-if="section === 'legal-privacy'"
                    type="privacy_policy"
                  />
                  <LegalSection
                    v-else-if="section === 'legal-terms'"
                    type="terms_of_service"
                  />
                  <LegalSection
                    v-else-if="section === 'legal-cancellation'"
                    type="cancellation_policy"
                  />
                </fieldset>
              </transition>
            </div>
          </template>
          <template #right>
            <div class="preview-pane">
              <div class="preview-pane__mode-control madlink-backdrop">
                <div class="preview-pane__device-selector">
                  <PreviewDeviceSelector
                    v-model="previewDeviceId"
                    :is-full-mode="previewMode === 'full'"
                    :pane-size="rightPaneSize"
                  />
                </div>
                <span
                  class="preview-pane__mode-label"
                  :class="{ 'preview-pane__mode-label--active': previewMode === 'mobile' }"
                  aria-hidden="true"
                >
                  <Smartphone :size="16" />
                </span>
                <MadlinkSwitch
                  id="page-preview-mode"
                  v-model="previewMode"
                  :true-value="'full'"
                  :false-value="'mobile'"
                  :aria-label="t('preview.mode')"
                />
                <span
                  class="preview-pane__mode-label"
                  :class="{ 'preview-pane__mode-label--active': previewMode === 'full' }"
                  aria-hidden="true"
                >
                  <Monitor :size="16" />
                </span>
                <Transition name="preview-open-link">
                  <OpenLinkButton
                    v-if="showPublicPageLink"
                    :url="publicUrl"
                  />
                </Transition>
              </div>
              <LivePreview
                @link-click="openPreviewLink"
                @avatar-click="openPreviewAvatar"
                :src="previewSrc"
                :mode="previewMode"
                :device="previewDevice"
              />
            </div>
          </template>
        </SplitPane>

        <!-- Mobile or Global: editor only -->
        <div
          v-else
          class="editor-panel editor-panel--mobile"
          :class="{
            'editor-panel--page': mode === 'page',
            'editor-panel--page-dirty': mode === 'page' && pageDraftStore.isDirty,
          }"
        >
          <transition
            name="page-fade"
            mode="out-in"
            appear
          >
            <fieldset
              :key="section"
              :disabled="isReadOnly"
              class="v-stack editor-fieldset"
            >
              <div
                v-if="isReadOnly"
                class="read-only-indicator"
              >
                {{ t('common.read_only') }}
              </div>
              <AboutAndLicensesPanel v-if="section === 'about-and-licenses'" />
              <GlobalSettingsView v-else-if="section === 'global-settings'" />
              <UserSettingsView v-else-if="section === 'user-settings'" />
              <ApiTokensView v-else-if="section === 'api-tokens'" />
              <MediaView v-else-if="section === 'media'" />
              <SharingView
                v-else-if="section === 'employee' || section === 'invite' || section === 'invites'"
                :section="section"
                @invited="onInvitationCreated"
              />
              <PageAssignmentView v-else-if="section === 'page-assignment'" />
              <AccountManagementView v-else-if="section === 'account-management'" />
              <SharingView
                v-else-if="section === 'all-invites'"
                section="all-invites"
              />
              <SecurityAuditView v-else-if="section === 'security-audit'" />
              <PageMediaEditor
                v-else-if="mediaFieldsOnly"
                :section="section"
              />
              <ProfileEditor v-else-if="section === 'profile'" />
              <LinkList
                v-else-if="section === 'links'"
                :activation="linkActivation"
                @activated="clearActivation"
              />
              <SupportEditor v-else-if="section === 'support'" />
              <ThemeTab v-else-if="section === 'theme'" />
              <AnalyticsDashboard v-else-if="section === 'analytics'" />
              <LegalPageAssignment v-else-if="section === 'legal'" />
              <LegalInfrastructureView v-else-if="section === 'legal-infrastructure'" />
              <LegalSection
                v-else-if="section === 'legal-imprint'"
                type="imprint"
              />
              <LegalSection
                v-else-if="section === 'legal-privacy'"
                type="privacy_policy"
              />
              <LegalSection
                v-else-if="section === 'legal-terms'"
                type="terms_of_service"
              />
              <LegalSection
                v-else-if="section === 'legal-cancellation'"
                type="cancellation_policy"
              />
            </fieldset>
          </transition>
        </div>
      </div>
    </div>

    <!-- Mobile preview sheet -->
    <MobilePreviewSheet
      v-if="!isDesktop && canPreview"
      v-model:open="showPreviewSheet"
      @link-click="openPreviewLink"
      @avatar-click="openPreviewAvatar"
      :src="previewSrc"
    />

    <FabSaveActions v-if="!isReadOnly && !usesOwnSaveActions" />
    <PageContentConflictDialog />
    <UnsavedChangesDialog />
    <SuccessToast
      v-model:open="invitationSentToastOpen"
      :msg="t('invitations.sent')"
    />
  </div>
</template>

<style scoped>
.editor-layout {
  display: flex;
  position: absolute;
  top: var(--inner-space);
  bottom: var(--inner-space);
  left: var(--inner-space);
  right: var(--inner-space);
  overflow: hidden;
  background: var(--background);
  border-radius: var(--radius-md);
}

.editor-fieldset {
  min-width: 0;
  margin: 0;
  padding: 0;
  border: 0;
}

.read-only-indicator {
  position: sticky;
  top: 0;
  z-index: 5;
  width: fit-content;
  padding: 6px 10px;
  color: var(--muted-foreground);
  font-family: var(--font-sans);
  font-size: 11px;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
  background: var(--card);
}

.editor-main {
  flex: 1;
  display: flex;
  flex-direction: column;
  overflow: hidden;
}

.editor-body {
  flex: 1;
  overflow: hidden;
}

.editor-panel {
  height: 100%;
  overflow-y: auto;
  padding: 0 var(--inner-space) var(--inner-space) 0;
}

.editor-panel--mobile {
  padding: 16px;
}

.preview-pane {
  height: 100%;
  display: flex;
  align-items: center;
  justify-content: center;
  background: var(--muted);
  border: 1px solid var(--border);
  border-top-right-radius: var(--radius-md);
  border-bottom-right-radius: var(--radius-md);
  position: relative;
  overflow: hidden;
}

.preview-pane__mode-control {
  position: absolute;
  min-height: 39px;
  top: 8px;
  z-index: 2;
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 7px 10px;
  color: var(--popover-foreground);
  border: 1px solid var(--border);
  border-radius: 999px;
  box-shadow: var(--shadow-md);
}

.preview-pane__mode-label {
  color: var(--muted-foreground);
  font-family: var(--font-sans);
  font-size: 12px;
  font-weight: 600;
  letter-spacing: 0.04em;
  line-height: 1;
  transition: color var(--transition);
}

.preview-pane__device-selector {
  width: 91px;
  display: flex;
  align-items: center;
  overflow: hidden;
  flex-shrink: 0;
}

.preview-pane__mode-label--active {
  color: var(--foreground);
}

.preview-open-link-enter-active,
.preview-open-link-leave-active {
  transition:
    width var(--transition-smooth),
    margin-left var(--transition-smooth),
    opacity var(--transition),
    transform var(--transition-smooth);
}

.preview-open-link-enter-from,
.preview-open-link-leave-to {
  width: 0;
  margin-left: -8px;
  opacity: 0;
  transform: translateX(-8px);
}

@media (prefers-reduced-motion: reduce) {
  .preview-open-link-enter-active,
  .preview-open-link-leave-active {
    transition: none;
  }
}

@media (max-width: 567px) {
  .editor-layout {
    position: relative;
    overflow-y: visible;
    height: 100%;
    top: 0;
    bottom: 0;
    left: 0;
    right: 0;
    margin: 0;
    border-radius: 0;
  }

  /* Lets the last content scroll clear of the floating preview button. */
  .editor-panel--page {
    padding-bottom: calc(84px + env(safe-area-inset-bottom));
  }

  .editor-panel--page-dirty {
    padding-bottom: calc(150px + env(safe-area-inset-bottom));
  }
}
</style>
