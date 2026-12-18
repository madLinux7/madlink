<script setup lang="ts">
import {
  PhTextT,
  PhLink,
  PhGlobe,
  PhTextAlignCenter,
  PhArrowsHorizontal,
  PhEyeSlash,
} from '@phosphor-icons/vue'
import { computed, nextTick, onBeforeUnmount, ref, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { TabsContent, TabsList, TabsRoot, TabsTrigger } from 'reka-ui'
import { Ban } from '@lucide/vue'
import MadlinkLoadingSpinner from '@/components/ui/MadlinkLoadingSpinner.vue'
import CharacterCount from '@/components/ui/CharacterCount.vue'
import { usePageStore } from '@/stores/page'
import { usePageDraftStore } from '@/stores/pageDraft'
import { useThemeStore } from '@/stores/theme'
import LinkTileFields from './LinkTileFields.vue'
import LinkButtonFields from './LinkButtonFields.vue'
import ScheduleEditor from './ScheduleEditor.vue'
import LinkRadioField from './LinkRadioField.vue'
import type { DraftLink, Link } from '@/types'
import { stageFavicon } from '@/api/page'
import type { StagedMedia } from '@/api/media'
import { useLinkMetadataWizard } from '@/composables/useLinkMetadataWizard'
import { URL_REGEX } from '@/utils/urls'

const props = defineProps<{ link: DraftLink; wizardEnabled?: boolean }>()
const emit = defineEmits<{ wizardComplete: [] }>()

const { t } = useI18n()
const draftStore = usePageDraftStore()
const pageStore = usePageStore()
const themeStore = useThemeStore()
const idPrefix = useId()

const activeTheme = computed(() =>
  themeStore.themes.find((theme) => theme.slug === draftStore.page?.theme),
)
const isTileTheme = computed(() => activeTheme.value?.link_type === 'link_tile')
const canWriteMedia = computed(() => draftStore.page?.permissions.media.write ?? false)
const isButtonTheme = computed(() => activeTheme.value?.link_type === 'link_button')
const titleVisibilityOptions = computed(() => [
  { value: 'visible', label: t('links.title_visible') },
  { value: 'hidden', label: t('links.title_hidden') },
])
const tileWidthOptions = computed(() => [
  { value: 'regular', label: t('links.tile_width_regular') },
  { value: 'full', label: t('links.tile_width_full') },
])
const faviconPositionOptions = computed(() => [
  { value: 'none', label: t('links.favicon_none') },
  { value: 'top-left', label: t('links.favicon_left') },
  { value: 'top-right', label: t('links.favicon_right') },
])
const titlePositionOptions = computed(() => [
  { value: 'top', label: t('links.title_top') },
  { value: 'center', label: t('links.title_center') },
  { value: 'bottom', label: t('links.title_bottom') },
])

function defaultForm(): Partial<DraftLink> {
  return {
    title: '',
    url: '',
    is_top: false,
    is_visible: true,
    custom_css: null,
    favicon_position: 'top-left',
    title_position: 'center',
    hide_title: false,
    thumbnail_position: 'left',
    thumbnail_type: 'rect',
    design_presets: null,
  }
}

const form = ref<Partial<DraftLink>>(defaultForm())
const FAVICON_DEBOUNCE_MS = 300
const AUTO_ANIMATE_DURATION_MS = 300
const MAX_CSS_CHARS = 2000
let faviconTimer: ReturnType<typeof setTimeout> | null = null
let faviconRequestRevision = 0
let faviconPending = false
let resolvedFaviconHost: string | null = null
let initializedUrl: string | undefined
let wizardUrlWasPasted = false

const wizardAvailable = ref(props.wizardEnabled === true)
const wizardTab = ref<'wizard' | 'manual'>(props.wizardEnabled ? 'wizard' : 'manual')
const continueButton = ref<HTMLButtonElement | null>(null)
const {
  loading: metadataLoading,
  resolved: metadataResolved,
  hasValidUrl: validWizardUrl,
  cancel: cancelMetadata,
  schedule: scheduleMetadata,
} = useLinkMetadataWizard(
  form,
  () => pageStore.page?.slug,
  () => wizardAvailable.value && wizardTab.value === 'wizard',
  () => canWriteMedia.value,
)

let scrollTimer: ReturnType<typeof setTimeout> | null = null
let scrollRevision = 0

function scrollAfterAnimation(
  findTarget: () => HTMLElement | null,
  block: ScrollLogicalPosition,
): void {
  const revision = ++scrollRevision
  if (scrollTimer) clearTimeout(scrollTimer)
  void nextTick(() => {
    scrollTimer = setTimeout(() => {
      requestAnimationFrame(() =>
        requestAnimationFrame(() => {
          if (revision !== scrollRevision) return
          findTarget()?.scrollIntoView({
            behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches
              ? 'auto'
              : 'smooth',
            block,
          })
          scrollTimer = null
        }),
      )
    }, AUTO_ANIMATE_DURATION_MS)
  })
}

function scrollToAddLink(): void {
  scrollAfterAnimation(() => document.getElementById('add-link-btn'), 'nearest')
}

watch(metadataResolved, (resolved) => {
  if (resolved && wizardAvailable.value && wizardTab.value === 'wizard') {
    scrollAfterAnimation(() => continueButton.value, 'center')
  }
})

function selectWizardTab(value: string | number): void {
  const tab = value === 'wizard' ? 'wizard' : 'manual'
  if (tab === 'manual') cancelMetadata()
  wizardTab.value = tab
  if (tab === 'wizard') scheduleMetadata()
  if (tab === 'manual') scrollToAddLink()
}

function continueToEditor(): void {
  cancelMetadata()
  wizardAvailable.value = false
  wizardTab.value = 'manual'
  emit('wizardComplete')
  scrollToAddLink()
}

function markWizardUrlPaste(): void {
  wizardUrlWasPasted = true
}

function faviconHost(url: string | undefined, requireWizardUrl = false): string | null {
  if (!url) return null
  if (requireWizardUrl && !URL_REGEX.test(url)) return null
  try {
    const parsed = new URL(url)
    return ['http:', 'https:'].includes(parsed.protocol) ? parsed.hostname.toLowerCase() : null
  } catch {
    return null
  }
}

watch(
  () => props.link,
  (link) => {
    const faviconChanged =
      link.favicon_url !== form.value.favicon_url || link.favicon_key !== form.value.favicon_key
    form.value = { ...link }
    initializedUrl = link.url
    if (faviconChanged) resolvedFaviconHost = link.favicon_url ? faviconHost(link.url) : null
  },
  { immediate: true },
)

watch(
  () => form.value.url,
  (url) => {
    if (url === initializedUrl) {
      initializedUrl = undefined
      return
    }

    const resolvePastedUrl = wizardUrlWasPasted
    wizardUrlWasPasted = false
    scheduleMetadata(resolvePastedUrl)

    const requestRevision = ++faviconRequestRevision
    if (faviconTimer) {
      clearTimeout(faviconTimer)
      faviconTimer = null
    }
    const requiresWizardUrl = wizardAvailable.value && wizardTab.value === 'wizard'
    const host = faviconHost(url, requiresWizardUrl)
    if (requiresWizardUrl && !host) {
      if (faviconPending) {
        faviconPending = false
        draftStore.endUpload()
      }
      return
    }
    if (host && host === resolvedFaviconHost && form.value.favicon_url) {
      if (faviconPending) {
        faviconPending = false
        draftStore.endUpload()
      }
      return
    }
    if (!faviconPending) {
      faviconPending = true
      draftStore.beginUpload()
    }

    faviconTimer = setTimeout(async () => {
      faviconTimer = null
      let favicon: Pick<DraftLink, 'favicon_url' | 'favicon_key'> = {
        favicon_url: null,
        favicon_key: null,
      }
      try {
        if (!url || !host || !pageStore.page) return
        const staged = await stageFavicon(pageStore.page.slug, url)
        favicon = { favicon_url: staged.url, favicon_key: staged.key }
      } catch {
        // URL validation remains visible; favicon retrieval is best effort.
      } finally {
        if (requestRevision === faviconRequestRevision && form.value.url === url) {
          form.value = { ...form.value, ...favicon }
          resolvedFaviconHost = favicon.favicon_url ? host : null
        }
        if (requestRevision === faviconRequestRevision && faviconPending) {
          faviconPending = false
          draftStore.endUpload()
        }
      }
    }, FAVICON_DEBOUNCE_MS)
  },
)

onBeforeUnmount(() => {
  scrollRevision += 1
  if (scrollTimer) clearTimeout(scrollTimer)
  faviconRequestRevision += 1
  if (faviconTimer) clearTimeout(faviconTimer)
  if (faviconPending) draftStore.endUpload()
})

const linkKey = computed(() => props.link.id ?? props.link.client_key)

watch(
  form,
  (value) => {
    const current = draftStore.links.find((link) => (link.id ?? link.client_key) === linkKey.value)
    if (
      current &&
      Object.entries(value).every(
        ([key, field]) => JSON.stringify(current[key as keyof DraftLink]) === JSON.stringify(field),
      )
    )
      return
    draftStore.setLinks(
      draftStore.links.map((link) =>
        (link.id ?? link.client_key) === linkKey.value ? { ...link, ...value } : link,
      ),
    )
  },
  { deep: true },
)

const titleError = computed(() => {
  const index = draftStore.links.findIndex((link) => (link.id ?? link.client_key) === linkKey.value)
  return draftStore.errors[`links.${index}.title`]
})
const urlError = computed(() => {
  const index = draftStore.links.findIndex((link) => (link.id ?? link.client_key) === linkKey.value)
  return draftStore.errors[`links.${index}.url`]
})

const cssError = computed(() => {
  void draftStore.isValid
  const index = draftStore.links.findIndex((link) => (link.id ?? link.client_key) === linkKey.value)
  return draftStore.errors[`links.${index}.custom_css`]
})

const scheduleErrors = computed(() => {
  const index = draftStore.links.findIndex((link) => (link.id ?? link.client_key) === linkKey.value)
  return {
    start: draftStore.errors[`links.${index}.schedule_start`],
    end: draftStore.errors[`links.${index}.schedule_end`],
  }
})

function onUpdate(data: Partial<Link>) {
  form.value = { ...form.value, ...data }
}

function onSelectThumbnail(media: StagedMedia) {
  form.value = { ...form.value, thumbnail_url: media.url, thumbnail_asset_key: media.key }
}

async function onDeleteThumbnail() {
  form.value = { ...form.value, thumbnail_url: null, thumbnail_asset_key: null }
}
</script>

<template>
  <div class="link-editor-panel">
    <TabsRoot
      :model-value="wizardTab"
      @update:model-value="selectWizardTab"
    >
      <div
        v-auto-animate="{ duration: AUTO_ANIMATE_DURATION_MS }"
        class="link-editor-panel__modes"
      >
        <TabsList
          v-if="wizardAvailable"
          class="wizard-tabs"
          :aria-label="t('links.editor_mode')"
        >
          <TabsTrigger
            class="wizard-tab"
            value="wizard"
            >{{ t('links.wizard') }}</TabsTrigger
          >
          <TabsTrigger
            class="wizard-tab"
            value="manual"
            >{{ t('links.manual') }}</TabsTrigger
          >
        </TabsList>

        <TabsContent
          v-if="wizardAvailable && wizardTab === 'wizard'"
          v-auto-animate="{ duration: AUTO_ANIMATE_DURATION_MS }"
          value="wizard"
          force-mount
          class="link-editor-panel__body wizard-content"
        >
          <div class="form-field">
            <label
              class="madlink-dense-label"
              :for="`${idPrefix}-wizard-url`"
              >{{ t('links.url') }}</label
            >
            <div class="wizard-input-wrap link-input-icon">
              <PhLink
                class="field-icon"
                :size="18"
                aria-hidden="true"
              />
              <input
                :id="`${idPrefix}-wizard-url`"
                data-create-link-url
                v-model="form.url"
                type="url"
                required
                :disabled="metadataLoading"
                :aria-busy="metadataLoading"
                @paste="markWizardUrlPaste"
              />
              <MadlinkLoadingSpinner
                v-if="metadataLoading"
                class="wizard-spinner"
                :label="t('links.metadata_loading')"
              />
            </div>
            <span
              v-if="urlError"
              class="form-error"
              >{{ urlError }}</span
            >
          </div>

          <div
            v-if="metadataResolved"
            class="form-field"
          >
            <label
              class="madlink-dense-label"
              :for="`${idPrefix}-wizard-title`"
              >{{ t('links.title') }}</label
            >
            <div class="link-input-icon">
              <PhTextT
                class="field-icon"
                :size="18"
                aria-hidden="true"
              />
              <input
                :id="`${idPrefix}-wizard-title`"
                v-model="form.title"
                type="text"
                :placeholder="t('links.metadata_title_failed')"
                :class="{ 'wizard-empty-title': !form.title }"
              />
            </div>
          </div>

          <div
            v-if="metadataResolved && canWriteMedia"
            class="form-field"
          >
            <label class="madlink-dense-label">{{ t('links.thumbnail') }}</label>
            <div
              v-if="form.thumbnail_url"
              class="wizard-thumbnail"
            >
              <img
                :src="form.thumbnail_url"
                alt=""
              />
            </div>
            <div
              v-else
              class="wizard-thumbnail wizard-thumbnail--failed"
              role="status"
            >
              <Ban
                :size="22"
                aria-hidden="true"
              />
              <span>{{ t('links.metadata_thumbnail_failed') }}</span>
            </div>
          </div>

          <button
            ref="continueButton"
            type="button"
            class="btn btn-primary wizard-continue"
            :disabled="!validWizardUrl || metadataLoading"
            @click="continueToEditor"
          >
            {{ t('links.continue') }}
          </button>
        </TabsContent>

        <TabsContent
          v-if="!wizardAvailable || wizardTab === 'manual'"
          value="manual"
          force-mount
          as-child
        >
          <div class="link-editor-panel__body">
            <div
              class="form-field"
              v-auto-animate
            >
              <label
                class="madlink-dense-label"
                :for="`${idPrefix}-title`"
                >{{ t('links.title') }}</label
              >
              <div class="link-input-icon">
                <PhTextT
                  class="field-icon"
                  :size="18"
                  aria-hidden="true"
                />
                <input
                  :id="`${idPrefix}-title`"
                  v-model="form.title"
                  type="text"
                  style="font-weight: bold"
                  required
                />
              </div>
              <span
                v-if="titleError"
                class="form-error"
                >{{ titleError }}</span
              >
            </div>

            <div
              class="form-field"
              v-auto-animate
            >
              <label
                class="madlink-dense-label"
                :for="`${idPrefix}-url`"
                >{{ t('links.url') }}</label
              >
              <div class="link-input-icon">
                <PhLink
                  class="field-icon"
                  :size="18"
                  aria-hidden="true"
                />
                <input
                  :id="`${idPrefix}-url`"
                  v-model="form.url"
                  type="text"
                  required
                />
              </div>
              <span
                v-if="urlError"
                class="form-error"
                >{{ urlError }}</span
              >
            </div>

            <LinkTileFields
              v-if="isTileTheme"
              :link="form"
              @update="onUpdate"
              @select-thumbnail="onSelectThumbnail"
              @delete-thumbnail="onDeleteThumbnail"
            />

            <LinkButtonFields
              v-if="isButtonTheme"
              :link="form"
              :id-prefix="idPrefix"
              @update="onUpdate"
              @select-thumbnail="onSelectThumbnail"
              @delete-thumbnail="onDeleteThumbnail"
            />

            <LinkRadioField
              :id="`${idPrefix}-tile-width`"
              :icon="PhArrowsHorizontal"
              :label="t('links.tile_width')"
              :model-value="form.is_top ? 'full' : 'regular'"
              :options="tileWidthOptions"
              :disabled-reason="isTileTheme ? null : t('links.tile_theme_required')"
              @update:model-value="form.is_top = $event === 'full'"
            />

            <LinkRadioField
              :icon="PhGlobe"
              :id="`${idPrefix}-favicon-position`"
              :label="t('links.favicon_position')"
              :model-value="form.favicon_position ?? 'top-left'"
              :options="faviconPositionOptions"
              @update:model-value="form.favicon_position = $event"
            />

            <LinkRadioField
              :icon="PhTextAlignCenter"
              :id="`${idPrefix}-title-position`"
              :label="t('links.title_position')"
              :model-value="form.title_position ?? 'center'"
              :options="titlePositionOptions"
              :disabled-reason="isTileTheme ? null : t('links.tile_theme_required')"
              @update:model-value="form.title_position = $event as Link['title_position']"
            />

            <LinkRadioField
              :icon="PhEyeSlash"
              :id="`${idPrefix}-title-visibility`"
              :label="t('links.title_visibility')"
              :model-value="form.hide_title ? 'hidden' : 'visible'"
              :options="titleVisibilityOptions"
              :disabled-reason="form.thumbnail_url ? null : t('links.thumbnail_required')"
              @update:model-value="form.hide_title = $event === 'hidden'"
            />

            <div class="form-field">
              <label
                class="madlink-dense-label"
                :for="`${idPrefix}-custom-css`"
                >{{ t('links.custom_css') }}</label
              >
              <textarea
                :id="`${idPrefix}-custom-css`"
                v-model="form.custom_css"
                class="css-textarea"
                :class="{ 'input-error': cssError }"
                rows="4"
                :maxlength="MAX_CSS_CHARS"
                placeholder="color: #FF0000;"
                :aria-invalid="cssError ? 'true' : undefined"
                :aria-describedby="cssError ? `${idPrefix}-custom-css-error` : undefined"
              />
              <Transition name="collapse">
                <span
                  v-if="cssError"
                  :id="`${idPrefix}-custom-css-error`"
                  class="form-error"
                  >{{ cssError }}</span
                >
              </Transition>
              <CharacterCount
                :count="form.custom_css?.length ?? 0"
                :max="MAX_CSS_CHARS"
              />
            </div>

            <ScheduleEditor
              :link="form"
              :errors="scheduleErrors"
              @update="onUpdate"
            />
          </div>
        </TabsContent>
      </div>
    </TabsRoot>
  </div>
</template>

<style scoped>
.link-input-icon {
  position: relative;
}
.link-input-icon input {
  padding-left: 40px;
}
.field-icon {
  position: absolute;
  left: 12px;
  top: 50%;
  transform: translateY(-50%);
  color: var(--muted-foreground);
  pointer-events: none;
}

.link-editor-panel {
  display: flex;
  flex-direction: column;
  gap: 16px;
  padding: 16px;
  border-top: 1px solid var(--border);
  background: color-mix(in oklch, var(--card) 78%, var(--muted));
}

.link-editor-panel__header {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 12px;
}

.link-editor-panel__title {
  font-size: 16px;
  font-weight: 600;
  letter-spacing: -0.015em;
}

.link-editor-panel__hint {
  color: var(--muted-foreground);
  font-size: 12px;
}

.link-editor-panel__body {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.link-editor-panel__modes {
  display: flex;
  flex-direction: column;
}

.wizard-tabs {
  display: flex;
  gap: 4px;
  margin-bottom: 16px;
  padding: 4px;
  border-radius: var(--radius-sm);
  background: var(--muted);
}

.wizard-tab {
  flex: 1;
  padding: 8px 12px;
  border-radius: calc(var(--radius-sm) - 2px);
  color: var(--muted-foreground);
  font-weight: 600;
}

.wizard-tab[data-state='active'] {
  color: var(--foreground);
  background: var(--card);
  box-shadow: var(--shadow-sm);
}

.wizard-input-wrap {
  position: relative;
}
.wizard-input-wrap input {
  width: 100%;
  padding-right: 38px;
}
.wizard-spinner {
  position: absolute;
  top: 50%;
  right: 12px;
  --loading-spinner-size: 18px;
  transform: translateY(-50%);
}
.wizard-empty-title::placeholder {
  font-style: italic;
}
.wizard-thumbnail {
  overflow: hidden;
  width: 100%;
  max-height: 220px;
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
  background: var(--secondary);
}
.wizard-thumbnail img {
  display: block;
  width: 100%;
  max-height: 220px;
  object-fit: cover;
}
.wizard-thumbnail--failed {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  min-height: 80px;
  padding: 16px;
  color: var(--muted-foreground);
}
.wizard-continue {
  align-self: flex-end;
}

.link-editor-panel__footer {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
  padding-top: 2px;
}

.css-textarea {
  font-family: var(--font-mono);
  font-size: 12px;
  resize: vertical;
}

@media (max-width: 640px) {
  .link-editor-panel__header {
    align-items: flex-start;
    flex-direction: column;
    gap: 2px;
  }

  .link-editor-panel__footer {
    justify-content: stretch;
  }

  .link-editor-panel__footer .btn {
    flex: 1;
    justify-content: center;
  }
}
</style>
