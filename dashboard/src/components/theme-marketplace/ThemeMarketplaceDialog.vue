<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { isAxiosError } from 'axios'
import {
  DialogRoot,
  DialogPortal,
  DialogOverlay,
  DialogContent,
  DialogTitle,
  DialogDescription,
} from 'reka-ui'
import { useAuthStore } from '@/stores/auth'
import { useThemeStore } from '@/stores/theme'
import * as api from '@/api/themeMarketplace'
import type {
  MarketplaceCatalog,
  MarketplaceTheme,
  ThemeUsage,
  MarketplaceNavigation,
  MarketplaceFilters,
} from '@/api/themeMarketplace'
import ThemeCatalogView from './ThemeCatalogView.vue'
import ThemeCatalogSearch from './ThemeCatalogSearch.vue'
import ThemeUpdatesView from './ThemeUpdatesView.vue'
import ThemeDetailDialog from './ThemeDetailDialog.vue'
import DialogCloseButton from '@/components/ui/DialogCloseButton.vue'
import SuccessToast from '@/components/ui/SuccessToast.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'

const props = defineProps<{
  open: boolean
  slug: string | null
  readOnly: boolean
  pageId: string
  returnFocus: HTMLElement | null
  fallbackFocus: HTMLElement | null
}>()
const emit = defineEmits<{ 'update:open': [open: boolean]; use: [slug: string, pageId: string] }>()
const { t, locale } = useI18n()
const navigation = ref<MarketplaceNavigation>({
  query: '',
  tag: 'all',
  origin: 'all',
  catalogPage: 1,
  localPage: 1,
  scrollTop: 0,
  tagScrollLeft: 0,
})
const filters = computed<MarketplaceFilters>(() => ({
  q: navigation.value.query,
  tag: navigation.value.tag === 'all' ? null : navigation.value.tag,
  catalog_origin:
    navigation.value.origin === 'official' || navigation.value.origin === 'community'
      ? navigation.value.origin
      : null,
  locale: locale.value === 'de' ? 'de' : 'en',
}))
const auth = useAuthStore()
const themeStore = useThemeStore()
const catalog = ref<MarketplaceCatalog | null>(null)
const detail = ref<MarketplaceTheme | null>(null)
const usage = ref<ThemeUsage | null>(null)
const busy = ref(false)
const tab = ref<'catalog' | 'updates'>('catalog')
const canUpdate = computed(() => auth.user?.role === 'superadmin')
const confirmRemove = ref(false)
const successOpen = ref(false)
const errorOpen = ref(false)
const successMessage = ref('')
const errorMessage = ref('')
const detailOpen = ref(false)
const detailLoading = ref(false)
const detailTrigger = ref<HTMLElement | null>(null)
const catalogHeader = ref<HTMLElement | null>(null)
const catalogLoading = ref(false)
const catalogFailed = ref(false)
let generation = 0
let detailGeneration = 0
let listGeneration = 0
watch(
  [
    () => filters.value.q,
    () => filters.value.tag,
    () => filters.value.catalog_origin,
    () => filters.value.locale,
  ],
  () => {
    if (props.open) void loadCatalog()
  },
)
const canRefresh = computed(() => auth.user?.global_theme_capabilities.install ?? false)
watch([tab, () => themeStore.themes], () => {
  if (props.open && tab.value === 'catalog') void loadCatalog()
})

watch(
  () => [props.open, props.slug, props.pageId] as const,
  async ([open]) => {
    ++generation
    ++listGeneration
    ++detailGeneration
    detailOpen.value = false
    detail.value = null
    usage.value = null
    confirmRemove.value = false
    busy.value = false
    if (!open) return
    tab.value = 'catalog'
    catalog.value = null
    if (props.slug) void openDetails(props.slug, props.returnFocus)
    await loadCatalog()
  },
  { immediate: true },
)

async function loadCatalog(): Promise<void> {
  const request = ++listGeneration
  catalogLoading.value = true
  catalogFailed.value = false
  try {
    const data = await api.getMarketplace(filters.value)
    if (request === listGeneration && props.open) catalog.value = data
  } catch (error) {
    if (request === listGeneration && props.open) {
      catalogFailed.value = true
      showError(error)
    }
  } finally {
    if (request === listGeneration && props.open) catalogLoading.value = false
  }
}

function showError(error: unknown): void {
  errorMessage.value = isAxiosError<{ message?: string }>(error)
    ? (error.response?.data?.message ?? t('marketplace.failed'))
    : t('marketplace.failed')
  errorOpen.value = true
}

async function openDetails(slug: string, trigger: HTMLElement | null = null): Promise<void> {
  const request = ++detailGeneration
  detailTrigger.value = trigger
  detail.value = null
  detailOpen.value = true
  detailLoading.value = true
  usage.value = null
  try {
    const theme = await api.getMarketplaceTheme(slug)
    if (request === detailGeneration && props.open) detail.value = theme
  } catch (error) {
    if (request === detailGeneration) {
      showError(error)
      closeDetails()
    }
  } finally {
    if (request === detailGeneration) detailLoading.value = false
  }
}

function closeDetails(): void {
  ++detailGeneration
  detailOpen.value = false
  detailLoading.value = false
  detail.value = null
  usage.value = null
  confirmRemove.value = false
  if (props.slug) emit('update:open', false)
}

async function act(
  action: 'refresh' | 'install' | 'uninstall' | 'usage',
  version?: number,
): Promise<void> {
  if (props.readOnly || busy.value) return
  const request = generation
  const detailRequest = detailGeneration
  const slug = detail.value?.slug
  busy.value = true
  try {
    if (action === 'refresh') await api.refreshCatalog()
    if (action === 'install' && slug && version && catalog.value?.catalog.revision) {
      await api.installTheme(slug, version, catalog.value.catalog.revision)
    }
    if (action === 'uninstall' && slug) await api.uninstallTheme(slug)
    if (action === 'usage' && slug) {
      const result = await api.getThemeUsage(slug)
      if (request === generation && detailRequest === detailGeneration) usage.value = result
      return
    }
    const [, theme] = await Promise.all([
      loadCatalog(),
      slug && action !== 'uninstall' ? api.getMarketplaceTheme(slug) : Promise.resolve(null),
      themeStore.fetch(true),
    ])
    if (request !== generation) return
    if (detailRequest === detailGeneration) {
      detail.value = theme
      usage.value = null
      confirmRemove.value = false
      if (action === 'uninstall') closeDetails()
    }
    successMessage.value = t(`marketplace.${action}_success`)
    successOpen.value = true
  } catch (error) {
    if (request === generation && (action !== 'usage' || detailRequest === detailGeneration)) {
      showError(error)
    }
  } finally {
    if (request === generation) busy.value = false
  }
}

function useTheme(): void {
  if (props.readOnly || !detail.value?.installed_valid || busy.value) return
  emit('use', detail.value.slug, props.pageId)
  emit('update:open', false)
}

function restoreFocus(event: Event): void {
  const target = props.returnFocus?.isConnected ? props.returnFocus : props.fallbackFocus
  if (target?.isConnected) {
    event.preventDefault()
    target.focus()
  }
}
</script>

<template>
  <DialogRoot
    :open="open && !slug"
    @update:open="emit('update:open', $event)"
  >
    <DialogPortal>
      <DialogOverlay class="dialog-overlay marketplace-overlay" />
      <DialogContent
        class="dialog-content marketplace-dialog"
        @close-auto-focus="restoreFocus"
      >
        <header
          ref="catalogHeader"
          class="marketplace-header"
        >
          <DialogTitle class="marketplace-title">Theme Marketplace</DialogTitle>
          <div
            v-if="canUpdate && !readOnly"
            class="marketplace-tabs"
            role="group"
            :aria-label="t('themeUpdates.navigation')"
          >
            <button
              type="button"
              class="marketplace-tab"
              :aria-pressed="tab === 'catalog'"
              @click="tab = 'catalog'"
            >
              {{ t('marketplace.catalog') }}
            </button>
            <button
              type="button"
              class="marketplace-tab"
              :aria-pressed="tab === 'updates'"
              @click="tab = 'updates'"
            >
              {{ t('themeUpdates.title') }}
            </button>
          </div>
          <DialogCloseButton class="marketplace-close" />
        </header>
        <DialogDescription class="sr-only">{{
          t('marketplace.catalog_description')
        }}</DialogDescription>
        <ThemeCatalogSearch
          v-if="!readOnly"
          v-model:navigation="navigation"
          :disabled="tab === 'updates'"
        />
        <Transition
          name="collapse"
          mode="out-in"
        >
          <ThemeUpdatesView v-if="tab === 'updates' && canUpdate && !readOnly" />
          <ThemeCatalogView
            v-else-if="catalog && !readOnly"
            :catalog="catalog"
            v-model:navigation="navigation"
            :busy="busy"
            :can-refresh="canRefresh"
            @details="openDetails"
            @refresh="act('refresh')"
          />
          <p
            v-else-if="catalogLoading"
            role="status"
          >
            {{ t('common.loading') }}
          </p>
          <div
            v-else-if="catalogFailed"
            class="catalog-error"
          >
            <p>{{ t('marketplace.catalog_unavailable_no_cache') }}</p>
            <button
              type="button"
              class="btn btn-secondary"
              @click="loadCatalog"
            >
              {{ t('marketplace.retry') }}
            </button>
          </div>
        </Transition>
        <ThemeDetailDialog
          v-if="!slug"
          :open="detailOpen"
          :theme="detail"
          :busy="busy"
          :loading="detailLoading"
          :read-only="readOnly"
          :usage="usage"
          :return-focus="detailTrigger"
          :fallback-focus="catalogHeader?.querySelector('button')"
          @update:open="closeDetails"
          @install="act('install', $event)"
          @uninstall="confirmRemove = true"
          @use="useTheme"
          @usage="act('usage')"
        >
          <ConfirmDialog
            :layer="204"
            v-model:open="confirmRemove"
            :title="t('marketplace.uninstall')"
            :description="t('marketplace.uninstall_confirm')"
            :loading="busy"
            danger
            @confirm="act('uninstall')"
          />
        </ThemeDetailDialog>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
  <ThemeDetailDialog
    v-if="slug"
    :open="open && detailOpen"
    :theme="detail"
    :busy="busy"
    :loading="detailLoading"
    :read-only="readOnly"
    :usage="usage"
    :return-focus="returnFocus?.isConnected ? returnFocus : fallbackFocus"
    @update:open="closeDetails"
    @install="act('install', $event)"
    @uninstall="confirmRemove = true"
    @use="useTheme"
    @usage="act('usage')"
  >
    <ConfirmDialog
      :layer="204"
      v-model:open="confirmRemove"
      :title="t('marketplace.uninstall')"
      :description="t('marketplace.uninstall_confirm')"
      :loading="busy"
      danger
      @confirm="act('uninstall')"
    />
  </ThemeDetailDialog>
  <SuccessToast
    v-model:open="successOpen"
    :msg="successMessage"
  />
  <ErrorToast
    v-model:open="errorOpen"
    :msg="errorMessage"
  />
</template>

<style scoped>
.marketplace-tabs {
  display: flex;
  grid-column: 1 / -1;
  grid-row: 2;
  justify-self: start;
  box-sizing: border-box;
  height: var(--marketplace-control-height);
  padding: 0.285714rem;
  border-radius: 0.714286rem;
  background: var(--secondary);
}
.marketplace-tab {
  min-height: 0;
  height: 100%;
  padding: 0 0.857143rem;
  border: 0;
  border-radius: 0.428571rem;
  background: transparent;
  color: var(--secondary-foreground);
  font: inherit;
  font-size: 1rem;
  font-weight: 600;
  white-space: nowrap;
  cursor: pointer;
  transition: background-color 0.15s;
}
.marketplace-tab:hover {
  background: var(--surface-hover);
}
.marketplace-tab[aria-pressed='true'] {
  background: color-mix(in oklch, var(--primary) 77%, transparent);
  color: var(--primary-foreground);
}
.marketplace-tab:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 2px;
}
.marketplace-dialog {
  --marketplace-control-height: 3.143rem;
  width: min(calc(100vw - 2.285714rem), 85.714286rem);
  max-width: 85.714286rem;
  max-height: calc(100dvh - 2.285714rem);
  overflow: hidden;
  display: flex;
  flex-direction: column;
  gap: 1.428571rem;
  padding: 1.428571rem;
  border-radius: 1.428571rem;
  color: var(--popover-foreground);
  background: var(--popover);
}
.marketplace-header {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: center;
  gap: 1.142857rem;
  flex-shrink: 0;
  min-height: 3.143rem;
}
.marketplace-title {
  font-family: var(--font-brand);
  font-size: 2rem;
  font-weight: 700;
  min-width: 0;
  overflow-wrap: anywhere;
}
.marketplace-close {
  grid-column: 2;
  grid-row: 1;
  min-width: 3.143rem;
  min-height: 3.143rem;
}
.marketplace-close:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 2px;
  box-shadow: 0 0 0 1px var(--foreground);
}
.catalog-error {
  display: grid;
  gap: 1.142857rem;
}
@media (min-width: 1024px) {
  .marketplace-dialog {
    --marketplace-search-width: min(calc((100vw - 2.285714rem) * 0.36), 30.857143rem);
  }
  .marketplace-header {
    grid-template-columns: minmax(0, 1fr) auto auto;
  }
  .marketplace-dialog:has(.catalog-search) .marketplace-header {
    grid-template-columns: minmax(0, 1fr) auto var(--marketplace-search-width) auto;
  }
  .marketplace-tabs {
    grid-column: 2;
    grid-row: 1;
  }
  .marketplace-close {
    grid-column: -2;
  }
}
@media (max-width: 1023px) {
  .marketplace-header {
    row-gap: 1.428571rem;
  }
  .marketplace-dialog:has(.catalog-search) .marketplace-close {
    position: absolute;
    top: 6rem;
    right: 1.428571rem;
  }
}
@media (max-width: 639px) {
  .marketplace-dialog {
    width: calc(100vw - 1.142857rem);
    max-height: calc(100dvh - 1.142857rem);
    padding: 1.142857rem;
    gap: 0.857143rem;
  }
  .marketplace-title {
    font-size: 1.714286rem;
  }
  .marketplace-header {
    row-gap: 0.857143rem;
  }
  .marketplace-dialog:has(.catalog-search) .marketplace-close {
    top: 5.142857rem;
    right: 1.142857rem;
  }
}
@media (prefers-reduced-motion: reduce) {
  .marketplace-dialog,
  .marketplace-overlay {
    animation: none;
  }
  .marketplace-dialog :deep(*) {
    transition-duration: 0s !important;
    animation: none !important;
  }
}
:global(.marketplace-select .madlink-select-field__item) {
  min-height: 44px;
}
</style>
