<script setup lang="ts">
import { PhCheck, PhWarningCircle } from '@phosphor-icons/vue'

import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  ToastClose,
  ToastDescription,
  ToastProvider,
  ToastRoot,
  ToastTitle,
  ToastViewport,
} from 'reka-ui'

export type ToastVariant = 'success' | 'error'

const props = withDefaults(
  defineProps<{
    msg: string
    variant: ToastVariant
    duration?: number
  }>(),
  {
    duration: 3000,
  },
)

const open = defineModel<boolean>('open', { default: false })
const { t } = useI18n()

const title = computed(() =>
  props.variant === 'success' ? t('common.success_title') : t('common.error_title'),
)
</script>

<template>
  <ToastProvider>
    <ToastRoot
      v-model:open="open"
      class="toast-root"
      :class="`toast-root--${props.variant}`"
      :duration="props.duration"
    >
      <div class="toast-content">
        <div
          class="toast-icon"
          aria-hidden="true"
        >
          <PhCheck
            v-if="props.variant === 'success'"
            :size="14"
          />
          <PhWarningCircle
            v-else
            :size="14"
          />
        </div>
        <div class="toast-text">
          <ToastTitle class="toast-title">{{ title }}</ToastTitle>
          <ToastDescription class="toast-desc">{{ props.msg }}</ToastDescription>
        </div>
      </div>
      <ToastClose as-child>
        <button class="toast-button">{{ t('common.ok') }}</button>
      </ToastClose>
    </ToastRoot>
    <Teleport to="body">
      <ToastViewport class="toast-viewport" />
    </Teleport>
  </ToastProvider>
</template>

<style>
.toast-viewport {
  position: fixed;
  z-index: 2147483647;
  top: 24px;
  right: 24px;
  display: flex;
  flex-direction: column;
  gap: 10px;
  width: 320px;
  max-width: calc(100vw - 32px);
  margin: 0;
  list-style: none;
  outline: none;
}

.toast-root {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  padding: 12px 16px;
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  background: var(--card);
  box-shadow: var(--shadow-md);
}

.toast-root--error {
  border-color: color-mix(in srgb, var(--destructive) 35%, var(--border));
}

.toast-root[data-state='open'] {
  animation: toast-slide-in 150ms cubic-bezier(0.16, 1, 0.3, 1);
}

.toast-root[data-state='closed'] {
  animation: toast-hide 100ms ease-in forwards;
}

.toast-root[data-swipe='move'] {
  transform: translateX(var(--reka-toast-swipe-move-x));
}

.toast-root[data-swipe='cancel'] {
  transform: translateX(0);
  transition: transform 200ms ease-out;
}

.toast-root[data-swipe='end'] {
  animation: toast-swipe-out 100ms ease-out forwards;
}

.toast-content {
  display: flex;
  min-width: 0;
  align-items: center;
  gap: 12px;
}

.toast-icon {
  display: flex;
  width: 24px;
  height: 24px;
  flex: 0 0 auto;
  align-items: center;
  justify-content: center;
  color: var(--success);
  font-size: 14px;
  font-weight: 800;
  border-radius: 50%;
  background: var(--success-subtle);
}

.toast-root--error .toast-icon {
  color: var(--destructive);
  background: var(--destructive-subtle);
}

.toast-text {
  display: flex;
  min-width: 0;
  flex-direction: column;
  gap: 2px;
}

.toast-title {
  color: var(--foreground);
  font-size: 14px;
  font-weight: 600;
}

.toast-desc {
  overflow-wrap: anywhere;
  color: var(--muted-foreground);
  font-size: 14px;
}

.toast-button {
  padding: 4px 12px;
  color: var(--foreground);
  font-size: 12px;
  font-weight: 500;
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
  background: var(--muted);
  cursor: pointer;
  transition: background var(--transition);
}

.toast-button:hover {
  background: var(--secondary);
}

.toast-button:focus-visible {
  outline: 2px solid var(--primary);
  outline-offset: 2px;
}

@keyframes toast-slide-in {
  from {
    transform: translateX(calc(100% + 24px));
  }
  to {
    transform: translateX(0);
  }
}

@keyframes toast-hide {
  from {
    opacity: 1;
  }
  to {
    opacity: 0;
  }
}

@keyframes toast-swipe-out {
  from {
    transform: translateX(var(--reka-toast-swipe-end-x));
  }
  to {
    transform: translateX(calc(100% + 24px));
  }
}

@media (max-width: 480px) {
  .toast-viewport {
    top: 16px;
    right: 16px;
    left: 16px;
    width: auto;
    max-width: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .toast-root[data-state='open'],
  .toast-root[data-state='closed'],
  .toast-root[data-swipe='end'] {
    animation: none;
  }
}
</style>
