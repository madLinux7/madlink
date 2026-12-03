<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import MarkdownIt from 'markdown-it'
import type { Legal } from '@/types'

const props = defineProps<{
  legal?: Legal | null
  saving?: boolean
}>()

const emit = defineEmits<{
  save: [data: Partial<Legal>]
  cancel: []
}>()

const { t } = useI18n()

const md = new MarkdownIt({ html: false, breaks: true, linkify: true })

// Images render as their (escaped) alt text, matching the server-side converter.
md.renderer.rules.image = (tokens, idx) =>
  md.utils.escapeHtml(tokens[idx].content)

const markdown = ref('')
const showPreview = ref(false)
const errors = ref<Record<string, string>>({})

const renderedPreview = computed(() => md.render(markdown.value || ''))

watch(
  () => props.legal,
  (l) => {
    if (l && !l.is_external) {
      markdown.value = l.content_markdown ?? ''
    } else {
      markdown.value = ''
    }
    errors.value = {}
  },
  { immediate: true },
)

function submit() {
  errors.value = {}
  if (!markdown.value.trim()) {
    errors.value.content_markdown = t('validation.required')
    return
  }

  emit('save', {
    content_markdown: markdown.value,
  })
}
</script>

<template>
  <div>
    <div class="markdown-tab__toolbar">
      <button
        class="btn btn-sm"
        :class="{ 'btn-primary': !showPreview }"
        @click="showPreview = false"
      >
        {{ t('common.edit') }}
      </button>
      <button
        class="btn btn-sm"
        :class="{ 'btn-primary': showPreview }"
        @click="showPreview = true"
      >
        {{ t('nav.preview') }}
      </button>
    </div>

    <textarea
      v-if="!showPreview"
      v-model="markdown"
      class="form-input form-textarea markdown-editor"
      rows="16"
      :placeholder="t('legal.markdown_placeholder')"
    />
    <div
      v-else
      class="markdown-preview"
      v-html="renderedPreview"
    ></div>

    <span
      v-if="errors.content_markdown"
      class="form-error"
      >{{ errors.content_markdown }}</span
    >

    <div class="form-actions">
      <button
        type="button"
        class="btn btn-secondary"
        @click="emit('cancel')"
      >
        {{ t('common.cancel') }}
      </button>
      <button
        type="button"
        class="btn btn-primary"
        :disabled="saving"
        @click="submit"
      >
        {{ saving ? t('common.saving') : t('common.save') }}
      </button>
    </div>
  </div>
</template>

<style scoped>
.markdown-tab__toolbar {
  display: flex;
  gap: 4px;
  margin-bottom: 12px;
}

.markdown-editor {
  font-family: var(--font-mono);
  font-size: 13px;
  line-height: 1.5;
  resize: vertical;
  min-height: 320px;
  width: 100%;
}

.markdown-preview {
  min-height: 320px;
  line-height: 1.6;
  font-size: 14px;
  padding: 8px;
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
  background: var(--muted);
}

.markdown-preview :deep(h1) {
  font-size: 20px;
  margin: 0 0 8px;
}
.markdown-preview :deep(h2) {
  font-size: 18px;
  margin: 12px 0 6px;
}
.markdown-preview :deep(h3) {
  font-size: 15px;
  margin: 10px 0 4px;
}
.markdown-preview :deep(ul),
.markdown-preview :deep(ol) {
  padding-left: 20px;
  margin: 6px 0;
}
.markdown-preview :deep(li) {
  margin: 2px 0;
}
.markdown-preview :deep(code) {
  background: var(--muted);
  padding: 1px 4px;
  border-radius: 3px;
  font-size: 12px;
}

.form-error {
  font-size: 11px;
  color: var(--destructive);
  display: block;
  margin-top: 4px;
}

.form-actions {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
  margin-top: 12px;
}
</style>
