<script setup lang="ts">
import '../../../../resources/views/legal/legal-content.css'
import { computed, ref, watch } from 'vue'
import {
  DialogRoot,
  DialogPortal,
  DialogOverlay,
  DialogContent,
  DialogTitle,
  DialogDescription,
  DialogClose,
} from 'reka-ui'
import { useI18n } from 'vue-i18n'
import MadlinkLoadingSpinner from '@/components/ui/MadlinkLoadingSpinner.vue'

type Language = 'de' | 'en'

const props = defineProps<{
  title: string
  trigger: HTMLButtonElement | null
  renderPreview: (lang: Language) => Promise<string>
}>()
const open = defineModel<boolean>('open', { required: true })
const { t } = useI18n()
const nested = computed(() => Boolean(props.trigger?.closest('.legal-dialog')))

const lang = ref<Language>('de')
const html = ref('')
const loading = ref(false)
const failed = ref(false)
let requestId = 0

async function render(langToRender: Language): Promise<void> {
  const id = ++requestId
  loading.value = true
  failed.value = false

  try {
    const rendered = await props.renderPreview(langToRender)
    if (id === requestId) {
      html.value = rendered
      lang.value = langToRender
    }
  } catch {
    if (id === requestId) failed.value = true
  } finally {
    if (id === requestId) loading.value = false
  }
}

watch(
  open,
  (isOpen) => {
    if (isOpen) {
      html.value = ''
      void render(lang.value)
    } else {
      requestId++
    }
  },
  { flush: 'sync' },
)

function restoreFocus(event: Event) {
  if (!props.trigger?.isConnected) return
  event.preventDefault()
  props.trigger.focus()
}
</script>

<template>
  <DialogRoot v-model:open="open">
    <DialogPortal>
      <DialogOverlay
        class="dialog-overlay"
        :class="{ 'legal-preview-overlay--nested': nested }"
      />
      <DialogContent
        class="dialog-content legal-preview"
        @close-auto-focus="restoreFocus"
      >
        <div class="legal-preview__header">
          <DialogTitle class="legal-preview__title"
            >{{ title }} – {{ t('nav.preview') }}</DialogTitle
          >
          <div class="legal-preview__lang">
            <button
              v-for="language in ['de', 'en'] as const"
              :key="language"
              type="button"
              class="lang-btn"
              :class="{ 'lang-btn--active': lang === language }"
              :aria-pressed="lang === language"
              @click="render(language)"
            >
              {{ language.toUpperCase() }}
            </button>
          </div>
          <DialogClose as-child>
            <button
              type="button"
              class="btn btn-secondary btn-sm"
            >
              {{ t('common.close') }}
            </button>
          </DialogClose>
        </div>
        <DialogDescription class="sr-only">{{ t('nav.preview') }}</DialogDescription>
        <p
          v-if="failed"
          class="legal-preview__error"
          role="alert"
        >
          {{ t('legal.preview_load_failed') }}
        </p>
        <div class="legal-preview__body">
          <div
            class="legal-preview__content"
            :aria-busy="loading"
            :inert="loading"
            v-html="html"
          ></div>
          <Transition name="preview-refresh">
            <div
              v-if="loading"
              class="legal-preview__loading madlink-backdrop"
              role="status"
            >
              <MadlinkLoadingSpinner :label="t('common.loading')" />
            </div>
          </Transition>
        </div>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>

<style scoped>
.legal-preview-overlay--nested {
  background: transparent;
  backdrop-filter: none;
}

:global(.legal-dialog:has([data-legal-preview-open])) {
  filter: brightness(0.55) blur(2px);
}


.legal-preview {
  z-index: 203;
  max-width: 720px;
  width: 90vw;
  height: min(85dvh, 760px);
  overflow: hidden;
  display: flex;
  flex-direction: column;
}

.legal-preview__header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  flex: none;
  gap: 12px;
  padding-bottom: 12px;
  border-bottom: 1px solid var(--border);
  margin-bottom: 12px;
}

.legal-preview__title {
  font-size: 16px;
  font-weight: 700;
  margin: 0;
}

.legal-preview__lang {
  display: flex;
  gap: 4px;
}

.lang-btn {
  border: 1px solid var(--border);
  background: transparent;
  color: var(--muted-foreground);
  font-size: 12px;
  font-weight: 600;
  padding: 3px 10px;
  border-radius: var(--radius-sm);
  cursor: pointer;
}

.lang-btn--active {
  background: var(--primary);
  color: var(--primary-foreground);
  border-color: var(--primary);
}

.legal-preview__content {
  --privacy-label: var(--muted-foreground);
  --privacy-border: var(--border);
  height: 100%;
  overflow-y: auto;
  line-height: 1.6;
  font-size: 14px;
  padding-right: 8px;
}

.legal-preview__content :deep(ul) {
  margin: 6px 0;
  padding-left: 20px;
}

.legal-preview__content :deep(li) {
  margin: 2px 0;
}

.legal-preview__body {
  position: relative;
  flex: 1;
  min-height: 0;
}

.legal-preview__loading {
  position: absolute;
  inset: 0;
  display: grid;
  place-items: center;
}

.legal-preview__error {
  margin-block: 0 12px;
  color: var(--destructive);
}

.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  padding: 0;
  margin: -1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  border: 0;
}
</style>
