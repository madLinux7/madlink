import { defineStore } from 'pinia'
import { ref } from 'vue'
import type { RouteLocationNormalized } from 'vue-router'

export const useSaveStore = defineStore('save', () => {
  const isDirty = ref(false)
  const showUnsavedDialog = ref(false)
  const pendingRoute = ref<RouteLocationNormalized | null>(null)
  const resolveRoute = ref<((proceed: boolean) => void) | null>(null)

  const saveAction = ref<(() => Promise<void>) | null>(null)
  const discardAction = ref<(() => void) | null>(null)
  const onSaveSuccess = ref<(() => void) | null>(null)

  function markDirty(saveFn: () => Promise<void>, discardFn?: () => void, successFn?: () => void) {
    isDirty.value = true
    saveAction.value = saveFn
    if (discardFn) discardAction.value = discardFn
    if (successFn) onSaveSuccess.value = successFn
  }

  function clearDirty() {
    isDirty.value = false
    saveAction.value = null
    discardAction.value = null
    onSaveSuccess.value = null
  }

  return {
    isDirty,
    showUnsavedDialog,
    pendingRoute,
    resolveRoute,
    saveAction,
    discardAction,
    onSaveSuccess,
    markDirty,
    clearDirty,
  }
})
