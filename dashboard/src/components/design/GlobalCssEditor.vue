<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import CharacterCount from '@/components/ui/CharacterCount.vue'
import { computed, ref, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { CodeXml } from '@lucide/vue'
import { usePageDraftStore } from '@/stores/pageDraft'

const { t } = useI18n()
const pageStore = usePageDraftStore()

const MAX_CHARS = 10000
const css = ref('')
const errorId = useId()
const cssError = computed(() => {
  void pageStore.isValid
  return pageStore.errors['design.custom_css']
})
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
      :class="{ 'input-error': cssError }"
      rows="8"
      :maxlength="MAX_CHARS"
      placeholder="/* Custom CSS */"
      :aria-invalid="cssError ? 'true' : undefined"
      :aria-describedby="cssError ? errorId : undefined"
      @input="onInput"
    />
    <Transition name="collapse">
      <span
        v-if="cssError"
        :id="errorId"
        class="form-error"
        >{{ cssError }}</span
      >
    </Transition>
    <CharacterCount
      :count="css.length"
      :max="MAX_CHARS"
    />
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
</style>
