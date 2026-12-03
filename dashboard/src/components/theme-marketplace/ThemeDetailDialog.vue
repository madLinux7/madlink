<script setup lang="ts">
import {
  DialogRoot,
  DialogPortal,
  DialogOverlay,
  DialogContent,
  DialogTitle,
  DialogDescription,
} from 'reka-ui'
import { onMounted, onBeforeUnmount, ref, computed, watch, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import type { MarketplaceTheme, ThemeUsage } from '@/api/themeMarketplace'
import DialogCloseButton from '@/components/ui/DialogCloseButton.vue'
import VerifiedThemeMark from './VerifiedThemeMark.vue'
import OfficialThemeMark from './OfficialThemeMark.vue'
import ThemeDetailView from './ThemeDetailView.vue'
const props = defineProps<{
  open: boolean
  theme: MarketplaceTheme | null
  busy: boolean
  loading: boolean
  readOnly: boolean
  usage: ThemeUsage | null
  returnFocus: HTMLElement | null
  fallbackFocus?: HTMLElement | null
}>()
defineEmits<{
  'update:open': [open: boolean]
  install: [version: number]
  uninstall: []
  use: []
  usage: []
}>()
const { t } = useI18n()
const selectedVersion = ref('installed')
watch(
  [() => props.open, () => props.theme?.slug],
  ([open, slug]) => {
    if (!open || !slug || !props.theme) return
    selectedVersion.value = props.theme.installed
      ? 'installed'
      : String(props.theme.versions[0]?.theme_version ?? '')
  },
  { immediate: true },
)
const displayedVersion = computed(() =>
  selectedVersion.value === 'installed'
    ? props.theme?.installed?.theme_version
    : Number(selectedVersion.value) || null,
)
const versionControls = useTemplateRef<HTMLElement>('versionControls')
const desktop = ref(false)
const desktopQuery = window.matchMedia('(min-width: 640px)')
function updateDesktop(): void {
  desktop.value = desktopQuery.matches
}
onMounted(() => {
  updateDesktop()
  desktopQuery.addEventListener('change', updateDesktop)
})
onBeforeUnmount(() => desktopQuery.removeEventListener('change', updateDesktop))
function restoreFocus(event: Event) {
  const target = props.returnFocus?.isConnected ? props.returnFocus : props.fallbackFocus
  if (target?.isConnected) {
    event.preventDefault()
    target.focus({ preventScroll: true })
  }
}
</script>
<template>
  <DialogRoot
    :open="open"
    @update:open="$emit('update:open', $event)"
  >
    <DialogPortal>
      <DialogOverlay class="dialog-overlay detail-overlay" />
      <DialogContent
        class="dialog-content detail-dialog"
        @close-auto-focus="restoreFocus"
      >
        <header class="detail-header">
          <div class="detail-identity">
            <DialogTitle class="detail-title"
              >{{ theme?.name ?? t('common.loading') }}
              <VerifiedThemeMark
                v-if="selectedVersion === 'installed' && theme?.installed?.verified"
                :historical="theme?.installed?.verification_historical" />
              <OfficialThemeMark v-if="theme?.origin === 'official'"
            /></DialogTitle>
            <span
              v-if="displayedVersion"
              class="installed-version"
              >v{{ displayedVersion }}</span
            >
          </div>
          <div
            ref="versionControls"
            class="header-version"
          />
          <DialogCloseButton class="detail-close" />
        </header>
        <DialogDescription class="sr-only">{{
          t('marketplace.detail_description')
        }}</DialogDescription>
        <div
          class="detail-scroll"
          :aria-busy="loading"
        >
          <Transition
            name="collapse"
            mode="out-in"
          >
            <p
              v-if="loading"
              role="status"
            >
              {{ t('common.loading') }}
            </p>
            <ThemeDetailView
              v-else-if="theme"
              :key="theme.slug"
              :theme="theme"
              v-model:selected-version="selectedVersion"
              :version-target="desktop ? versionControls : null"
              :read-only="readOnly"
              :busy="busy"
              :usage="usage"
              @install="$emit('install', $event)"
              @uninstall="$emit('uninstall')"
              @use="$emit('use')"
              @usage="$emit('usage')"
            />
          </Transition>
        </div>
        <slot />
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>
<style scoped>
.detail-overlay {
  z-index: 202;
}
.detail-dialog {
  z-index: 203;
  display: flex;
  flex-direction: column;
  gap: 1.428571rem;
  width: min(calc(100vw - 2.285714rem), 64rem);
  max-height: calc(100dvh - 2.285714rem);
  padding: 1.428571rem;
  border-radius: 1.428571rem;
  overflow: hidden;
  background: var(--popover);
  color: var(--popover-foreground);
}
.detail-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1.142857rem;
  flex-shrink: 0;
}
.detail-identity {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 0.571429rem;
  min-width: 0;
}
.installed-version {
  color: var(--muted-foreground);
  font: 0.928571rem var(--font-mono);
}
.header-version {
  margin-left: auto;
  flex: 0 1 16rem;
  min-width: 0;
}
.header-version:empty {
  display: none;
}
.header-version :deep(.madlink-select-field__trigger) {
  min-height: 3.143rem;
}
.detail-title {
  display: inline-flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 0.428571rem;
  font-family: var(--font-brand);
  font-size: 2rem;
  overflow-wrap: anywhere;
  min-width: 0;
}
.detail-close {
  min-width: 3.143rem;
  min-height: 3.143rem;
  flex-shrink: 0;
}
.detail-close:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 2px;
  box-shadow: 0 0 0 1px var(--foreground);
}
.detail-scroll {
  overflow-y: auto;
  min-height: 0;
  padding: 0.285714rem;
  padding-bottom: 0;
  overscroll-behavior: contain;
}
@media (max-width: 639px) {
  .detail-dialog {
    width: calc(100vw - 1.142857rem);
    max-height: calc(100dvh - 1.142857rem);
    padding: 1.142857rem;
  }
  .detail-identity {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.571429rem;
    min-width: 0;
  }
  .installed-version {
    color: var(--muted-foreground);
    font: 0.928571rem var(--font-mono);
  }
  .header-version {
    margin-left: auto;
    flex: 0 1 16rem;
    min-width: 0;
  }
  .header-version:empty {
    display: none;
  }
  .detail-title {
    display: inline-flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.428571rem;
    font-size: 1.714286rem;
  }
}
@media (prefers-reduced-motion: reduce) {
  .detail-dialog,
  .detail-overlay {
    animation: none;
  }
  .detail-dialog :deep(*) {
    transition-duration: 0s !important;
    animation: none !important;
  }
}
</style>
