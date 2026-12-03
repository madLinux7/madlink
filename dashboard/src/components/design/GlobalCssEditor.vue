<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { CodeXml } from '@lucide/vue'
import { usePageDraftStore } from '@/stores/pageDraft'

const { t } = useI18n()
const pageStore = usePageDraftStore()

const MAX_CHARS = 10000
const css = ref('')
let saveTimer: ReturnType<typeof setTimeout> | null = null

watch(
  () => pageStore.page?.custom_css,
  (val) => {
    css.value = val ?? ''
  },
  { immediate: true },
)

function onInput() {
  if (saveTimer) clearTimeout(saveTimer)
  saveTimer = setTimeout(() => {
    pageStore.patchPage({ custom_css: css.value || null })
  }, 300)
}
</script>

<template>
  <BorderHeadingCard
    :icon="CodeXml"
    :title="t('theme.global_css')"
    :description="t('theme.global_css_desc')"
  >
    <textarea
      v-model="css"
      class="css-editor"
      rows="8"
      :maxlength="MAX_CHARS"
      placeholder="/* Custom CSS */"
      @input="onInput"
    />
    <div class="char-count">{{ css.length }} / {{ MAX_CHARS }}</div>
  </BorderHeadingCard>
</template>

<style scoped>
.css-editor {
  font-family: var(--font-mono);
  font-size: 12px;
  line-height: 1.6;
  resize: vertical;
  min-height: 160px;
}

.char-count {
  font-size: 11px;
  color: var(--muted-foreground);
  text-align: right;
  margin-top: 4px;
}
</style>
