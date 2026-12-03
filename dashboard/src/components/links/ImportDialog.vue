<script setup lang="ts">
import MadlinkSwitch from '@/components/ui/MadlinkSwitch.vue'
import { PhImage, PhTrash } from '@phosphor-icons/vue'

import { computed, ref } from 'vue'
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
import DialogCloseButton from '@/components/ui/DialogCloseButton.vue'
import type { ScrapeResult } from '@/types'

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
const results = ref<ScrapeResult[]>([])
const importThumbnails = ref(false)
const canWriteMedia = computed(() => pageStore.page?.permissions.media.write ?? false)

async function handleScrape() {
  if (!url.value) return
  if (!pageStore.page) return

  loading.value = true
  errorMsg.value = ''
  results.value = []

  try {
    const data = await scrapeLinks(pageStore.page.slug, url.value, importThumbnails.value)
    if (data.links.length === 0) {
      errorMsg.value = t('import.empty_results')
    } else {
      results.value = data.links
    }
  } catch {
    errorMsg.value = t('import.error')
  } finally {
    loading.value = false
  }
}

function removeResult(index: number) {
  results.value.splice(index, 1)
}

async function handleImport() {
  if (!pageStore.page || results.value.length === 0) return

  loading.value = true
  try {
    const slug = pageStore.page.slug
    const imported = results.value.map((result) =>
      draftStore.addLink({
        title: result.title,
        url: result.url,
        thumbnail_url: null,
        thumbnail_position: importThumbnails.value && result.thumbnail_url ? 'left' : null,
        thumbnail_type: importThumbnails.value && result.thumbnail_url ? 'rect' : null,
      }),
    )
    await Promise.all(
      imported.map(async (link, index) => {
        const key = link.client_key!
        const result = results.value[index]
        const patch: Partial<typeof link> = {}
        const favicon = await stageFavicon(slug, result.url).catch(() => null)
        if (favicon) Object.assign(patch, { favicon_key: favicon.key, favicon_url: favicon.url })
        if (importThumbnails.value && result.thumbnail_url) {
          draftStore.beginUpload()
          try {
            const thumbnail = await stageRemoteMedia(slug, 'link-thumbnail', result.thumbnail_url)
            Object.assign(patch, {
              thumbnail_asset_key: thumbnail.key,
              thumbnail_url: thumbnail.url,
            })
          } finally {
            draftStore.endUpload()
          }
        }
        draftStore.setLinks(
          draftStore.links.map((item) => (item.client_key === key ? { ...item, ...patch } : item)),
        )
      }),
    )
    emit('imported')
    handleClose()
  } catch {
    errorMsg.value = t('import.error')
  } finally {
    loading.value = false
  }
}

function handleClose() {
  url.value = ''
  errorMsg.value = ''
  results.value = []
  importThumbnails.value = false
  emit('update:open', false)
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
              {{ t('import.dialog_title') }}
            </DialogTitle>
            <DialogDescription class="import-dialog__desc">
              {{ t('import.dialog_desc') }}
            </DialogDescription>
          </div>
          <DialogCloseButton @click="handleClose" />
        </div>

        <div class="import-dialog__body">
          <div
            v-if="results.length === 0"
            class="scrape-form"
          >
            <div class="input-group">
              <input
                v-model="url"
                type="url"
                class="input"
                :placeholder="t('import.url_placeholder')"
                @keyup.enter="handleScrape"
              />
              <button
                class="btn btn-primary"
                :disabled="!url || loading"
                @click="handleScrape"
              >
                {{ loading ? '...' : t('import.btn_scrape') }}
              </button>
            </div>
            <label
              v-if="canWriteMedia"
              class="switch-label switch-label--inline"
            >
              <MadlinkSwitch
                v-model="importThumbnails"
                large
              />
              <span>{{ t('import.switch_thumbnails') }}</span>
            </label>
          </div>

          <div
            v-else
            class="results-list"
          >
            <div
              v-for="(res, idx) in results"
              :key="idx"
              class="result-item"
            >
              <div
                v-if="importThumbnails"
                class="result-thumbnail"
              >
                <!-- Remote thumbnails are not loaded: the dashboard CSP allows only own images. -->
                <div class="thumbnail-placeholder">
                  <PhImage
                    v-if="res.thumbnail_url"
                    :size="24"
                    aria-hidden="true"
                  />
                </div>
              </div>
              <div class="result-inputs">
                <input
                  v-model="res.title"
                  class="input"
                  type="text"
                />
                <input
                  v-model="res.url"
                  class="input"
                  type="url"
                />
              </div>
              <button
                class="btn btn-danger btn-icon"
                @click="removeResult(idx)"
              >
                <PhTrash
                  :size="16"
                  aria-hidden="true"
                />
              </button>
            </div>
          </div>

          <div
            v-if="errorMsg"
            class="error-msg"
          >
            {{ errorMsg }}
          </div>
        </div>

        <div class="import-dialog__footer">
          <small class="supported-platforms">{{ t('import.supported_platforms') }}</small>
          <div class="footer-actions">
            <button
              v-if="results.length > 0"
              class="btn btn-primary"
              :disabled="loading"
              @click="handleImport"
            >
              {{ loading ? '...' : t('import.btn_import_list') }}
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

/* .import-dialog__body {
  margin-bottom: 16px;
} */

.input-group {
  display: flex;
  gap: 8px;
}

.input-group .input {
  flex: 1;
}

.results-list {
  display: flex;
  flex-direction: column;
  gap: 12px;
  max-height: 636px;
  overflow-y: auto;
  padding-right: 8px;
}

.result-item {
  display: flex;
  gap: 8px;
  align-items: center;
  background: var(--muted);
  padding: 12px;
  border-radius: 8px;
  border: 1px solid var(--border);
}

.result-inputs {
  flex: 1;
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.btn-icon {
  padding: 8px;
  display: flex;
  align-items: center;
  justify-content: center;
  height: auto;
  border: none;
  background: transparent;
  color: var(--destructive);
  cursor: pointer;
}
.btn-icon:hover {
  background: var(--destructive-subtle);
  border-radius: 6px;
}

.switch-label--inline {
  margin: 16px 0;
}

.switch-label {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 14px;
  cursor: pointer;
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
  margin-top: 16px;
}

.supported-platforms {
  color: var(--muted-foreground);
}

.footer-actions {
  display: flex;
  gap: 12px;
}

.result-thumbnail {
  width: 64px;
  flex-shrink: 0;
  display: flex;
  align-items: center;
  justify-content: center;
}

.thumbnail-placeholder {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 64px;
  height: 64px;
  color: var(--muted-foreground);
  border-radius: 6px;
  border: 1px dashed var(--border);
  background: var(--background);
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
