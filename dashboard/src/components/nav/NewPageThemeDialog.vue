<script setup lang="ts">
import { DialogRoot, DialogPortal, DialogOverlay, DialogContent, DialogTitle, DialogDescription } from 'reka-ui'
import { useI18n } from 'vue-i18n'
import ThemeCardGrid from '@/components/design/ThemeCardGrid.vue'
import DialogCloseButton from '@/components/ui/DialogCloseButton.vue'

defineProps<{ busy: boolean }>()
const open = defineModel<boolean>('open', { required: true })
const emit = defineEmits<{ select: [theme: string] }>()

const { t } = useI18n()
</script>

<template>
  <DialogRoot v-model:open="open">
    <DialogPortal>
      <DialogOverlay class="dialog-overlay new-page-theme-overlay" />
      <DialogContent class="dialog-content new-page-theme-dialog">
        <DialogTitle class="dialog-title">{{ t('page_switcher.theme_dialog_title') }}</DialogTitle>
        <DialogDescription class="new-page-theme-dialog__desc">
          {{ t('page_switcher.theme_dialog_desc') }}
        </DialogDescription>
        <div
          class="new-page-theme-dialog__grid"
          :aria-busy="busy"
        >
          <ThemeCardGrid
            :disabled="busy"
            @select="emit('select', $event)"
          />
        </div>
        <DialogCloseButton class="dialog-close" />
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>

<style scoped>
/* The page switcher stays visible behind this dialog; it is dimmed instead of a second backdrop. */
.new-page-theme-overlay {
  z-index: 202;
  background: transparent;
  backdrop-filter: none;
}

:global(.dialog-content:has([data-theme-dialog-open])) {
  filter: brightness(0.55) blur(2px);
}

.new-page-theme-dialog {
  z-index: 203;
  width: min(90vw, 640px);
  display: flex;
  flex-direction: column;
}

.dialog-title {
  margin: 0 0 6px;
  padding-right: 40px;
  font-weight: 600;
  font-size: 18px;
  color: var(--foreground);
}

.dialog-close {
  position: absolute;
  top: 16px;
  right: 16px;
}

.new-page-theme-dialog__desc {
  margin: 0 0 16px;
  font-size: 14px;
  color: var(--muted-foreground);
}

.new-page-theme-dialog__grid {
  min-height: 0;
  overflow: auto;
}
</style>
