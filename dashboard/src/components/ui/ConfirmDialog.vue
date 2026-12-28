<script setup lang="ts">
import {
  DialogRoot,
  DialogPortal,
  DialogOverlay,
  DialogContent,
  DialogTitle,
  DialogDescription,
} from 'reka-ui'
import DialogCloseButton from '@/components/ui/DialogCloseButton.vue'
import { useI18n } from 'vue-i18n'

defineProps<{
  id?: string
  open: boolean
  title: string
  description?: string
  confirmText?: string
  cancelText?: string
  danger?: boolean
  loading?: boolean
  layer?: number
  hideCancel?: boolean
}>()

const emit = defineEmits<{
  (e: 'update:open', value: boolean): void
  (e: 'confirm'): void
  (e: 'cancel'): void
  (e: 'closeAutoFocus', event: Event): void
}>()

const { t } = useI18n()

function handleClose() {
  emit('update:open', false)
  emit('cancel')
}

function handleConfirm() {
  emit('confirm')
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
      <DialogOverlay
        class="dialog-overlay"
        :style="layer ? { zIndex: layer } : undefined"
      />
      <DialogContent
        :id="id"
        class="dialog-content confirm-dialog"
        :style="layer ? { zIndex: layer + 1 } : undefined"
        @close-auto-focus="emit('closeAutoFocus', $event)"
      >
        <div class="confirm-dialog__header">
          <div>
            <DialogTitle class="confirm-dialog__title">
              {{ title }}
            </DialogTitle>
            <DialogDescription
              v-if="description"
              class="confirm-dialog__desc"
            >
              {{ description }}
            </DialogDescription>
            <slot name="details" />
          </div>
          <DialogCloseButton @click="handleClose" />
        </div>

        <div class="confirm-dialog__footer">
          <button
            v-if="!hideCancel"
            class="btn btn-secondary"
            :disabled="loading"
            @click="handleClose"
          >
            {{ cancelText || t('common.cancel') }}
          </button>
          <button
            class="btn"
            :class="danger ? 'btn-danger' : 'btn-primary'"
            :disabled="loading"
            @click="handleConfirm"
          >
            {{ confirmText || t('common.confirm') }}
          </button>
        </div>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>

<style scoped>
.confirm-dialog {
  max-width: 400px;
  width: 90vw;
}

.confirm-dialog__title {
  font-size: 18px;
  font-weight: 600;
  margin-bottom: 8px;
}

.confirm-dialog__desc {
  font-size: 14px;
  color: var(--muted-foreground);
  line-height: 1.5;
  overflow-wrap: anywhere;
}

.confirm-dialog__header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  margin-bottom: 24px;
}

.confirm-dialog__footer {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 12px;
  margin-top: 24px;
}

.confirm-dialog__footer .btn {
  min-width: 0;
  max-width: 100%;
  min-height: 44px;
  white-space: normal;
  overflow-wrap: anywhere;
  justify-content: center;
}

@media (max-width: 480px) {
  .confirm-dialog__footer {
    flex-direction: column-reverse;
  }

  .confirm-dialog__footer .btn {
    width: 100%;
    justify-content: center;
  }
}
</style>
