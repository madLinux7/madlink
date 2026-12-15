<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import {
  DialogContent,
  DialogDescription,
  DialogOverlay,
  DialogPortal,
  DialogRoot,
  DialogTitle,
  VisuallyHidden,
} from 'reka-ui'
import DialogCloseButton from '@/components/ui/DialogCloseButton.vue'
import LivePreview from './LivePreview.vue'

const props = defineProps<{
  src: string
}>()

const { t } = useI18n()
const open = defineModel<boolean>('open', { required: true })
const emit = defineEmits<{ 'link-click': [key: string]; 'avatar-click': [] }>()
let pendingClick: (() => void) | null = null

// The editor may only move once the sheet has closed and given up the focus.
function closeThen(emitClick: () => void): void {
  pendingClick = emitClick
  open.value = false
}

function onCloseAutoFocus(event: Event): void {
  if (pendingClick === null) return
  event.preventDefault()
  const emitClick = pendingClick
  pendingClick = null
  emitClick()
}
</script>

<template>
  <DialogRoot v-model:open="open">
    <DialogPortal>
      <DialogOverlay class="preview-sheet-backdrop" />
      <DialogContent
        class="preview-sheet"
        @close-auto-focus="onCloseAutoFocus"
      >
        <div class="preview-sheet__header">
          <DialogTitle class="preview-sheet__title">{{ t('nav.preview') }}</DialogTitle>
          <VisuallyHidden>
            <DialogDescription>{{ t('preview.full') }}</DialogDescription>
          </VisuallyHidden>
          <DialogCloseButton
            :aria-label="t('common.close')"
            :title="t('common.close')"
          />
        </div>
        <div class="preview-sheet__body">
          <LivePreview
            :src="props.src"
            mode="full"
            @link-click="closeThen(() => emit('link-click', $event))"
            @avatar-click="closeThen(() => emit('avatar-click'))"
          />
        </div>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>

<style scoped>
.preview-sheet-backdrop {
  position: fixed;
  inset: 0;
  background: var(--overlay);
  z-index: 100;
}

.preview-sheet-backdrop[data-state='open'] {
  animation: preview-backdrop-in 200ms ease-out;
}

.preview-sheet-backdrop[data-state='closed'] {
  animation: preview-backdrop-out 150ms ease-in;
}

.preview-sheet {
  position: fixed;
  inset: 0;
  width: 100%;
  height: 100vh;
  height: 100dvh;
  background: var(--card);
  z-index: 101;
  display: flex;
  flex-direction: column;
  overflow: hidden;
  outline: none;
}

.preview-sheet[data-state='open'] {
  animation: preview-sheet-in 240ms cubic-bezier(0.16, 1, 0.3, 1);
}

.preview-sheet[data-state='closed'] {
  animation: preview-sheet-out 180ms ease-in;
}

.preview-sheet__header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  min-height: var(--topbar-height);
  padding: env(safe-area-inset-top) max(16px, env(safe-area-inset-right)) 0
    max(16px, env(safe-area-inset-left));
  border-bottom: 1px solid var(--border);
  flex-shrink: 0;
}

.preview-sheet__title {
  font-size: 15px;
  font-weight: 650;
  letter-spacing: -0.01em;
}

.preview-sheet__body {
  flex: 1;
  min-height: 0;
  overflow: hidden;
  background: var(--muted);
}

@keyframes preview-backdrop-in {
  from {
    opacity: 0;
  }
  to {
    opacity: 1;
  }
}

@keyframes preview-backdrop-out {
  from {
    opacity: 1;
  }
  to {
    opacity: 0;
  }
}

@keyframes preview-sheet-in {
  from {
    transform: translateY(100%);
  }
  to {
    transform: translateY(0);
  }
}

@keyframes preview-sheet-out {
  from {
    transform: translateY(0);
  }
  to {
    transform: translateY(100%);
  }
}

@media (prefers-reduced-motion: reduce) {
  .preview-sheet-backdrop[data-state],
  .preview-sheet[data-state] {
    animation: none;
  }
}
</style>
