<script setup lang="ts">
import { PhArrowCounterClockwise, PhFloppyDisk } from '@phosphor-icons/vue'
import { computed, ref, watch } from 'vue'
import SuccessToast from './SuccessToast.vue'
import { useI18n } from 'vue-i18n'
import ErrorToast from './ErrorToast.vue'
import { usePageDraftStore } from '@/stores/pageDraft'

const errorOpen = ref(false)
const successOpen = ref(false)
const errorMessage = ref('')
const { t } = useI18n()
const draft = usePageDraftStore()
watch(
  () => draft.quotaError || draft.saveError,
  (message) => {
    errorMessage.value = message
    errorOpen.value = Boolean(message)
  },
)
watch(
  () => draft.baseline,
  () => {
    errorOpen.value = false
    successOpen.value = false
    errorMessage.value = ''
  },
  { flush: 'sync' },
)
const showFab = computed(() => draft.isDirty)
const saveTitle = computed(() => {
  if (draft.isValid) return 'Save page'
  if (draft.errors['design.custom_css']) return t('theme.global_css_save_blocked')
  const link = draft.links.find((_link, index) => draft.errors[`links.${index}.custom_css`])
  if (link)
    return t('links.custom_css_save_blocked', {
      title: link.title.trim() || t('links.untitled'),
    })
  return 'Resolve draft errors before saving'
})

async function save(): Promise<void> {
  const savedBaseline = draft.baseline
  errorOpen.value = false
  successOpen.value = false
  errorMessage.value = ''
  try {
    await draft.save()
    successOpen.value = true
  } catch {
    if (draft.baseline !== savedBaseline) return
    errorMessage.value = draft.quotaError || draft.saveError || t('common.error')
    errorOpen.value = true
  }
}
</script>

<template>
  <ErrorToast
    v-model:open="errorOpen"
    :msg="errorMessage"
  />
  <SuccessToast
    v-model:open="successOpen"
    :msg="t('media.page_saved')"
  />
  <transition name="fab-scale">
    <button
      v-if="showFab"
      class="fab fab-save"
      type="button"
      :disabled="draft.saving || !draft.isValid"
      :title="saveTitle"
      @click="save"
    >
      <PhFloppyDisk
        :size="30"
        weight="duotone"
      />
    </button>
  </transition>

  <transition name="fab-scale">
    <button
      v-if="showFab"
      class="fab fab-restore"
      type="button"
      :disabled="draft.saving || draft.uploadCount > 0"
      title="Restore saved state"
      @click="draft.discard"
    >
      <PhArrowCounterClockwise
        :size="22"
        weight="duotone"
      />
    </button>
  </transition>
</template>

<style scoped>
.fab {
  position: fixed;
  border-radius: 50%;
  background: var(--primary);
  color: var(--primary-foreground);
  display: flex;
  align-items: center;
  justify-content: center;
  box-shadow: var(--shadow-md);
  z-index: 1000;
  cursor: pointer;
  transition:
    background var(--transition),
    opacity var(--transition);
  border: none;
}
.fab:disabled {
  cursor: not-allowed;
  opacity: 0.5;
}
.fab-save {
  bottom: 18px;
  right: 18px;
  width: 56px;
  height: 56px;
}
.fab-restore {
  bottom: 30px;
  right: 78px;
  width: 36px;
  height: 36px;
}
.fab:not(:disabled):hover {
  background: var(--primary-hover);
}
.fab-scale-enter-active,
.fab-scale-leave-active {
  transition:
    transform 0.3s ease,
    opacity 0.3s ease;
}
.fab-scale-enter-from,
.fab-scale-leave-to {
  transform: scale(0);
  opacity: 0;
}
</style>
