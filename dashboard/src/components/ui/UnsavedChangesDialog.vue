<script setup lang="ts">
import { computed, shallowRef } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import {
  DialogRoot,
  DialogPortal,
  DialogOverlay,
  DialogContent,
  DialogTitle,
  DialogDescription,
} from 'reka-ui'
import { useSaveStore } from '@/stores/save'
import DialogCloseButton from '@/components/ui/DialogCloseButton.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
import SuccessToast from '@/components/ui/SuccessToast.vue'
import { usePageDraftStore } from '@/stores/pageDraft'

const { t } = useI18n()
const saveStore = useSaveStore()
const router = useRouter()
const draft = usePageDraftStore()
const saving = shallowRef(false)
const busy = computed(() => saving.value || draft.saving)
const errorOpen = shallowRef(false)
const successOpen = shallowRef(false)

const open = computed({
  get: () => saveStore.showUnsavedDialog,
  set: (val) => {
    saveStore.showUnsavedDialog = val
  },
})

function handleClose() {
  if (busy.value) return
  saveStore.showUnsavedDialog = false
  saveStore.pendingRoute = null
}

async function handleSave(): Promise<void> {
  if (busy.value || !saveStore.saveAction || !draft.isValid) return
  saving.value = true
  errorOpen.value = false
  successOpen.value = false
  try {
    await saveStore.saveAction()
    if (saveStore.isDirty) return
    successOpen.value = true
    saveStore.showUnsavedDialog = false
    const pendingRoute = saveStore.pendingRoute
    saveStore.pendingRoute = null
    if (pendingRoute) await router.push(pendingRoute)
  } catch {
    // The editor already announces quota and field-specific save errors.
    errorOpen.value = !draft.quotaError && !draft.saveError
  } finally {
    saving.value = false
  }
}

function handleDiscard() {
  if (busy.value || draft.uploadCount > 0) return
  if (saveStore.discardAction) {
    saveStore.discardAction()
  }
  saveStore.clearDirty()
  saveStore.showUnsavedDialog = false
  if (saveStore.pendingRoute) {
    router.push(saveStore.pendingRoute)
    saveStore.pendingRoute = null
  }
}
</script>

<template>
  <ErrorToast
    v-model:open="errorOpen"
    :msg="t('common.error')"
  />
  <SuccessToast
    v-model:open="successOpen"
    :msg="t('media.page_saved')"
  />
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
      <DialogContent
        class="dialog-content unsaved-dialog"
        :aria-busy="busy"
      >
        <div class="unsaved-dialog__header">
          <div>
            <DialogTitle class="unsaved-dialog__title">
              {{ t('dialog.unsaved.title') }}
            </DialogTitle>
            <DialogDescription class="unsaved-dialog__desc">
              {{ t('dialog.unsaved.desc') }}
            </DialogDescription>
          </div>
          <DialogCloseButton
            :disabled="busy"
            @click="handleClose"
          />
        </div>

        <div class="unsaved-dialog__footer">
          <button
            class="btn btn-secondary"
            :disabled="busy"
            @click="handleClose"
          >
            {{ t('dialog.unsaved.abort') }}
          </button>
          <div class="actions-right">
            <button
              class="btn btn-ghost discard-action"
              :disabled="busy || draft.uploadCount > 0"
              @click="handleDiscard"
            >
              {{ t('dialog.unsaved.dont_save') }}
            </button>
            <button
              class="btn btn-primary"
              :disabled="busy || !draft.isValid || !saveStore.saveAction"
              @click="handleSave"
            >
              {{ t(busy ? 'common.saving' : 'dialog.unsaved.save') }}
            </button>
          </div>
        </div>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>

<style scoped>
.unsaved-dialog {
  max-width: 640px;
  width: 90vw;
}

.unsaved-dialog__title {
  font-size: 18px;
  font-weight: 600;
  margin-bottom: 8px;
}

.unsaved-dialog__desc {
  font-size: 14px;
  color: var(--muted-foreground);
  line-height: 1.5;
}

.unsaved-dialog__header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  margin-bottom: 24px;
}

.unsaved-dialog__footer {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  justify-content: space-between;
  align-items: center;
  margin-top: 24px;
}

.discard-action {
  color: var(--destructive);
}

.actions-right {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 12px;
  margin-left: auto;
}

.unsaved-dialog__footer .btn {
  flex-shrink: 0;
  white-space: nowrap;
}

@media (max-width: 560px) {
  .unsaved-dialog__footer,
  .actions-right {
    width: 100%;
    flex-direction: column-reverse;
  }

  .unsaved-dialog__footer {
    align-items: stretch;
    gap: 10px;
  }

  .unsaved-dialog__footer .btn {
    width: 100%;
    justify-content: center;
  }
}
</style>
