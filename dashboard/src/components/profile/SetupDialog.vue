<script setup lang="ts">
import MadlinkSwitch from '@/components/ui/MadlinkSwitch.vue'
import { PhImage } from '@phosphor-icons/vue'
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  DialogRoot,
  DialogPortal,
  DialogOverlay,
  DialogContent,
  DialogTitle,
  DialogDescription,
} from 'reka-ui'
import { scrapeLinks } from '@/api/import'
import { usePageStore } from '@/stores/page'
import { usePageDraftStore } from '@/stores/pageDraft'
import { stageFavicon, stageRemoteMedia } from '@/api/page'
import type { DraftLink } from '@/types'
import DialogCloseButton from '@/components/ui/DialogCloseButton.vue'
import type { FullScrapeResult } from '@/types'

defineProps<{
  open: boolean
}>()

const emit = defineEmits<{
  (e: 'update:open', value: boolean): void
  (e: 'imported'): void
}>()

const { t } = useI18n()
const pageStore = usePageStore()
const draftStore = usePageDraftStore()

const url = ref('')
const loading = ref(false)
const errorMsg = ref('')
const results = ref<FullScrapeResult | null>(null)

const importPicture = ref(true)
const importName = ref(true)
const importDescription = ref(true)
const importSeoTitle = ref(true)
const importSeoDescription = ref(true)
const importSocialLinks = ref(true)
const importLinks = ref(true)

async function handleScrape() {
  if (!url.value) return
  if (!pageStore.page) return

  loading.value = true
  errorMsg.value = ''
  results.value = null

  try {
    const data = await scrapeLinks(pageStore.page.slug, url.value, true)

    importPicture.value = !!data.profile.picture_url
    importName.value = !!data.profile.name
    importDescription.value = !!data.profile.description
    importSeoTitle.value = !!data.profile.seo_title
    importSeoDescription.value = !!data.profile.seo_description
    importSocialLinks.value = data.profile.social_links.length > 0
    importLinks.value = data.links.length > 0

    results.value = data
  } catch {
    errorMsg.value = t('setup_assistant.error')
  } finally {
    loading.value = false
  }
}

async function handleImport() {
  if (!pageStore.page || !results.value) return

  loading.value = true
  errorMsg.value = ''

  try {
    const slug = pageStore.page.slug
    const profile = results.value.profile
    draftStore.patchPage({
      ...(importName.value && profile.name ? { title: profile.name } : {}),
      ...(importDescription.value ? { bio: profile.description } : {}),
      ...(importSeoTitle.value ? { seo_title: profile.seo_title } : {}),
      ...(importSeoDescription.value ? { seo_description: profile.seo_description } : {}),
      ...(importSocialLinks.value ? { social_links: profile.social_links } : {}),
    })

    if (importPicture.value && profile.picture_url) {
      draftStore.beginUpload()
      try {
        const picture = await stageRemoteMedia(slug, 'profile-image', profile.picture_url)
        draftStore.patchPage({ image_asset_key: picture.key, image_url: picture.url })
      } finally {
        draftStore.endUpload()
      }
    }

    if (importLinks.value) {
      const links: DraftLink[] = results.value.links.map((item, index) => ({
        client_key: `setup-link-${crypto.randomUUID()}`,
        title: item.title,
        url: item.url,
        thumbnail_url: null,
        thumbnail_position: null,
        thumbnail_type: null,
        favicon_url: null,
        favicon_position: 'top-left',
        title_position: 'center',
        hide_title: false,
        is_top: false,
        custom_css: null,
        design_presets: null,
        sort_order: index,
        is_visible: true,
        schedule_start: null,
        schedule_end: null,
      }))
      draftStore.setLinks(links)
      await Promise.all(
        links.map(async (link) => {
          const favicon = await stageFavicon(slug, link.url).catch(() => null)
          if (!favicon) return
          draftStore.setLinks(
            draftStore.links.map((item) =>
              item.client_key === link.client_key
                ? { ...item, favicon_key: favicon.key, favicon_url: favicon.url }
                : item,
            ),
          )
        }),
      )
    }

    emit('imported')
    handleClose()
  } catch {
    errorMsg.value = t('setup_assistant.error')
  } finally {
    loading.value = false
  }
}

function handleClose() {
  url.value = ''
  errorMsg.value = ''
  results.value = null
  emit('update:open', false)
}

function handleBack() {
  results.value = null
  errorMsg.value = ''
}
</script>

<template>
  <DialogRoot
    :open="open"
    @update:open="
      (v) => {
        if (!v) handleClose()
      }
    "
  >
    <DialogPortal>
      <DialogOverlay class="dialog-overlay" />
      <DialogContent class="dialog-content import-dialog">
        <div class="import-dialog__header">
          <div>
            <DialogTitle class="import-dialog__title">
              {{ t('setup_assistant.dialog_title') }}
            </DialogTitle>
            <DialogDescription class="import-dialog__desc">
              {{ t('setup_assistant.dialog_desc') }}
            </DialogDescription>
          </div>
          <DialogCloseButton @click="handleClose" />
        </div>

        <div class="import-dialog__body">
          <div
            v-if="!results"
            class="scrape-form"
          >
            <div class="input-group">
              <input
                v-model="url"
                type="url"
                class="input"
                :placeholder="'https://...'"
                @keyup.enter="handleScrape"
              />
              <button
                class="btn btn-primary"
                :disabled="!url || loading"
                @click="handleScrape"
              >
                {{ loading ? t('setup_assistant.scraping') : t('setup_assistant.btn_scrape') }}
              </button>
            </div>
            <div
              v-if="errorMsg"
              class="error-msg"
            >
              {{ errorMsg }}
            </div>
          </div>

          <div
            v-else
            class="results-list"
          >
            <div class="setup-warning">
              {{ t('setup_assistant.overwrite_warning') }}
            </div>

            <label
              class="switch-label result-item"
              :class="{ disabled: !results.profile.picture_url }"
            >
              <div class="switch-label-content">
                <span class="label-text">{{ t('setup_assistant.toggle_picture') }}</span>
                <span class="label-preview">
                  <!-- Remote pictures are not loaded: the dashboard CSP allows only own images. -->
                  <PhImage
                    v-if="results.profile.picture_url"
                    :size="20"
                    aria-hidden="true"
                  />
                  <span
                    v-else
                    class="not-found"
                    >{{ t('setup_assistant.not_found') }}</span
                  >
                </span>
              </div>
              <MadlinkSwitch
                v-model="importPicture"
                large
                :disabled="!results.profile.picture_url"
              />
            </label>

            <label
              class="switch-label result-item"
              :class="{ disabled: !results.profile.name }"
            >
              <div class="switch-label-content">
                <span class="label-text">{{ t('setup_assistant.toggle_name') }}</span>
                <span class="label-preview">
                  <span v-if="results.profile.name">{{ results.profile.name }}</span>
                  <span
                    v-else
                    class="not-found"
                    >{{ t('setup_assistant.not_found') }}</span
                  >
                </span>
              </div>
              <MadlinkSwitch
                v-model="importName"
                large
                :disabled="!results.profile.name"
              />
            </label>

            <label
              class="switch-label result-item"
              :class="{ disabled: !results.profile.description }"
            >
              <div class="switch-label-content">
                <span class="label-text">{{ t('setup_assistant.toggle_description') }}</span>
                <span class="label-preview">
                  <span
                    v-if="results.profile.description"
                    class="truncate"
                    >{{ results.profile.description }}</span
                  >
                  <span
                    v-else
                    class="not-found"
                    >{{ t('setup_assistant.not_found') }}</span
                  >
                </span>
              </div>
              <MadlinkSwitch
                v-model="importDescription"
                large
                :disabled="!results.profile.description"
              />
            </label>

            <label
              class="switch-label result-item"
              :class="{ disabled: !results.profile.seo_title }"
            >
              <div class="switch-label-content">
                <span class="label-text">{{ t('setup_assistant.toggle_seo_title') }}</span>
                <span class="label-preview">
                  <span
                    v-if="results.profile.seo_title"
                    class="truncate"
                    >{{ results.profile.seo_title }}</span
                  >
                  <span
                    v-else
                    class="not-found"
                    >{{ t('setup_assistant.not_found') }}</span
                  >
                </span>
              </div>
              <MadlinkSwitch
                v-model="importSeoTitle"
                large
                :disabled="!results.profile.seo_title"
              />
            </label>

            <label
              class="switch-label result-item"
              :class="{ disabled: !results.profile.seo_description }"
            >
              <div class="switch-label-content">
                <span class="label-text">{{ t('setup_assistant.toggle_seo_description') }}</span>
                <span class="label-preview">
                  <span
                    v-if="results.profile.seo_description"
                    class="truncate"
                    >{{ results.profile.seo_description }}</span
                  >
                  <span
                    v-else
                    class="not-found"
                    >{{ t('setup_assistant.not_found') }}</span
                  >
                </span>
              </div>
              <MadlinkSwitch
                v-model="importSeoDescription"
                large
                :disabled="!results.profile.seo_description"
              />
            </label>

            <label
              class="switch-label result-item"
              :class="{ disabled: results.profile.social_links.length === 0 }"
            >
              <div class="switch-label-content">
                <span class="label-text">{{ t('setup_assistant.toggle_social_links') }}</span>
                <span class="label-preview">
                  <span v-if="results.profile.social_links.length > 0">{{
                    t('setup_assistant.items_count', { count: results.profile.social_links.length })
                  }}</span>
                  <span
                    v-else
                    class="not-found"
                    >{{ t('setup_assistant.not_found') }}</span
                  >
                </span>
              </div>
              <MadlinkSwitch
                v-model="importSocialLinks"
                large
                :disabled="results.profile.social_links.length === 0"
              />
            </label>

            <label
              class="switch-label result-item"
              :class="{ disabled: results.links.length === 0 }"
            >
              <div class="switch-label-content">
                <span class="label-text">{{ t('setup_assistant.toggle_links') }}</span>
                <span class="label-preview">
                  <span v-if="results.links.length > 0">{{
                    t('setup_assistant.items_count', { count: results.links.length })
                  }}</span>
                  <span
                    v-else
                    class="not-found"
                    >{{ t('setup_assistant.not_found') }}</span
                  >
                </span>
              </div>
              <MadlinkSwitch
                v-model="importLinks"
                large
                :disabled="results.links.length === 0"
              />
            </label>

            <div
              v-if="errorMsg"
              class="error-msg"
            >
              {{ errorMsg }}
            </div>
          </div>
        </div>

        <div
          class="import-dialog__footer"
          v-if="results"
        >
          <button
            class="btn btn-secondary"
            @click="handleBack"
            :disabled="loading"
          >
            {{ t('setup_assistant.btn_back') }}
          </button>
          <div class="footer-actions">
            <button
              class="btn btn-primary"
              :disabled="
                loading ||
                (!importPicture &&
                  !importName &&
                  !importDescription &&
                  !importSeoTitle &&
                  !importSeoDescription &&
                  !importSocialLinks &&
                  !importLinks)
              "
              @click="handleImport"
            >
              {{ loading ? t('setup_assistant.importing') : t('setup_assistant.btn_import') }}
            </button>
          </div>
        </div>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>

<style scoped>
.import-dialog {
  max-width: 600px;
  width: 90vw;
}

.import-dialog__title {
  font-size: 18px;
  font-weight: 600;
  margin-bottom: 8px;
}

.import-dialog__desc {
  font-size: 14px;
  color: var(--muted-foreground);
  line-height: 1.5;
}

.import-dialog__header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  margin-bottom: 24px;
}

.input-group {
  display: flex;
  gap: 8px;
}

.input-group .input {
  flex: 1;
}

.setup-warning {
  background: var(--destructive-subtle);
  color: var(--destructive);
  border-radius: 8px;
  font-size: 14px;
  padding: 16px;
  margin-bottom: 8px;
}

.results-list {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.result-item {
  display: flex;
  gap: 12px;
  align-items: center;
  justify-content: space-between;
  background: var(--muted);
  padding: 16px;
  border-radius: 8px;
  border: 1px solid var(--border);
}

.result-item.disabled {
  opacity: 0.6;
  pointer-events: none;
}

.switch-label-content {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.label-text {
  font-weight: 500;
  font-size: 14px;
}

.label-preview {
  font-size: 13px;
  color: var(--muted-foreground);
}

.not-found {
  font-style: italic;
  color: var(--muted-foreground);
}

.truncate {
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
  max-width: 400px;
}

.switch-label {
  display: flex;
  align-items: center;
  gap: 8px;
  cursor: pointer;
  margin: 0;
}

.error-msg {
  color: var(--destructive);
  font-size: 14px;
  margin-top: 12px;
}

.import-dialog__footer {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  margin-top: 24px;
}

.footer-actions {
  display: flex;
  gap: 12px;
}

@media (max-width: 560px) {
  .input-group,
  .import-dialog__footer,
  .footer-actions {
    align-items: stretch;
    flex-direction: column;
  }

  .footer-actions .btn,
  .import-dialog__footer > .btn {
    width: 100%;
    justify-content: center;
  }
}
</style>
