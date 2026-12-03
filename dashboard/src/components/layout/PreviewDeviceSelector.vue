<script setup lang="ts">
import { PhCheck } from '@phosphor-icons/vue'
import { Smartphone } from '@lucide/vue'
import { Monitor } from '@lucide/vue'

import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger } from 'reka-ui'
import type { PagePreviewDevice, PagePreviewDeviceCategory, PagePreviewDeviceId } from '@/types'
import {
  getPagePreviewDevice,
  PAGE_PREVIEW_DEVICE_CATEGORIES,
  PAGE_PREVIEW_DEVICES,
} from '@/utils/previewDevices'

const props = defineProps<{
  modelValue: PagePreviewDeviceId
  isFullMode: boolean
  paneSize: { width: number; height: number } | null
}>()

const emit = defineEmits<{
  'update:modelValue': [value: PagePreviewDeviceId]
}>()

const { t } = useI18n()
const isOpen = ref(false)

const selectedDevice = computed(() => getPagePreviewDevice(props.modelValue))
const displayedSize = computed(() =>
  props.isFullMode && props.paneSize
    ? props.paneSize
    : {
        width: selectedDevice.value.width,
        height: selectedDevice.value.height,
      },
)

const groupedDevices = computed(() =>
  PAGE_PREVIEW_DEVICE_CATEGORIES.map((category) => ({
    category,
    devices: PAGE_PREVIEW_DEVICES.filter((device) => device.category === category),
  })),
)

function categoryLabel(category: PagePreviewDeviceCategory): string {
  return t(`preview.device_groups.${category}`)
}

function selectDevice(device: PagePreviewDevice): void {
  emit('update:modelValue', device.id)
  isOpen.value = false
}

watch(
  () => props.isFullMode,
  (isFullMode) => {
    if (isFullMode) {
      isOpen.value = false
    }
  },
)
</script>

<template>
  <PopoverRoot v-model:open="isOpen">
    <PopoverTrigger as-child>
      <button
        class="preview-device-trigger"
        type="button"
        :disabled="isFullMode"
        :title="t('preview.select_device')"
        :aria-label="
          t('preview.selected_device', {
            device: selectedDevice.name,
            width: selectedDevice.width,
            height: selectedDevice.height,
          })
        "
      >
        <span
          :key="isFullMode ? 'full' : 'mobile'"
          class="preview-device-trigger__icon"
          aria-hidden="true"
        >
          <Monitor v-if="isFullMode" />
          <Smartphone v-else />
        </span>
        <span class="preview-device-trigger__size">
          {{ displayedSize.width }}×{{ displayedSize.height }}
        </span>
      </button>
    </PopoverTrigger>

    <PopoverPortal>
      <PopoverContent
        class="preview-device-popover"
        side="bottom"
        align="center"
        :side-offset="10"
        :collision-padding="12"
      >
        <div class="preview-device-popover__heading">{{ t('preview.device_size') }}</div>

        <div
          v-for="group in groupedDevices"
          :key="group.category"
          class="preview-device-group"
        >
          <div class="preview-device-group__title">
            {{ categoryLabel(group.category) }}
          </div>
          <div class="preview-device-group__items">
            <button
              v-for="device in group.devices"
              :key="device.id"
              type="button"
              class="preview-device-option"
              :class="{ 'preview-device-option--active': device.id === modelValue }"
              :aria-pressed="device.id === modelValue"
              @click="selectDevice(device)"
            >
              <span class="preview-device-option__name">{{ device.name }}</span>
              <span class="preview-device-option__size">
                {{ device.width }}×{{ device.height }}
              </span>
              <PhCheck
                class="preview-device-option__check"
                :size="16"
                aria-hidden="true"
              />
            </button>
          </div>
        </div>
      </PopoverContent>
    </PopoverPortal>
  </PopoverRoot>
</template>

<style scoped>
.preview-device-trigger {
  min-width: 91px;
  height: 25px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  padding: 0 8px;
  overflow: hidden;
  color: var(--muted-foreground);
  background: var(--secondary);
  border: 1px solid var(--border);
  border-radius: 999px;
  cursor: pointer;
  transition:
    color var(--transition),
    background var(--transition),
    border-color var(--transition);
}

.preview-device-trigger:not(:disabled):hover,
.preview-device-trigger:not(:disabled)[data-state='open'] {
  color: var(--foreground);
  background: var(--surface-hover);
  border-color: var(--ring);
}

.preview-device-trigger:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 2px;
}

.preview-device-trigger:disabled {
  cursor: default;
  transition: none;
}

.preview-device-trigger__icon {
  width: 17px;
  height: 17px;
  display: grid;
  place-items: center;
  flex: 0 0 17px;
  overflow: hidden;
  animation: preview-device-icon-scale 300ms ease-in-out;
}

@keyframes preview-device-icon-scale {
  0%,
  100% {
    transform: scale(1);
  }

  50% {
    transform: scale(0.5);
  }
}

.preview-device-trigger__icon svg {
  width: 17px;
  height: 17px;
  display: block;
  fill: none;
  stroke: currentColor;
}

.preview-device-trigger__size {
  font-family: var(--font-sans);
  font-size: 10px;
  font-weight: 600;
  line-height: 1;
  white-space: nowrap;
}
</style>

<style>
.preview-device-popover {
  width: min(380px, calc(100vw - 24px));
  max-height: min(650px, calc(100vh - 76px));
  padding: 14px;
  overflow-y: auto;
  color: var(--popover-foreground);
  background: var(--popover);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  box-shadow: var(--shadow-lg);
  backdrop-filter: blur(18px);
  z-index: 1000;
  transform-origin: var(--reka-popover-content-transform-origin);
  animation: preview-device-popover-in 150ms ease;
}

.preview-device-popover__heading {
  margin: 0 4px 12px;
  font-size: 14px;
  font-weight: 650;
}

.preview-device-group + .preview-device-group {
  margin-top: 14px;
}

.preview-device-group__title {
  margin: 0 4px 5px;
  color: var(--muted-foreground);
  font-family: var(--font-sans);
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
}

.preview-device-group__items {
  display: grid;
  gap: 2px;
}

.preview-device-option {
  width: 100%;
  min-height: 34px;
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto 16px;
  align-items: center;
  gap: 10px;
  padding: 7px 9px;
  color: var(--foreground);
  text-align: left;
  background: transparent;
  border: 1px solid transparent;
  border-radius: 8px;
  cursor: pointer;
  transition:
    background var(--transition),
    border-color var(--transition);
}

.preview-device-option:hover {
  background: var(--secondary);
}

.preview-device-option:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: -2px;
}

.preview-device-option--active {
  color: var(--primary);
  background: color-mix(in oklch, var(--primary) 10%, transparent);
  border-color: color-mix(in oklch, var(--primary) 34%, transparent);
}

.preview-device-option__name {
  min-width: 0;
  overflow: hidden;
  font-size: 12px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.preview-device-option__size {
  color: var(--muted-foreground);
  font-family: var(--font-sans);
  font-size: 10px;
  white-space: nowrap;
}

.preview-device-option__check {
  color: var(--primary);
  font-size: 12px;
  opacity: 0;
}

.preview-device-option--active .preview-device-option__check {
  opacity: 1;
}

@keyframes preview-device-popover-in {
  from {
    opacity: 0;
    transform: scale(0.97) translateY(-4px);
  }

  to {
    opacity: 1;
    transform: scale(1) translateY(0);
  }
}

@media (prefers-reduced-motion: reduce) {
  .preview-device-popover {
    animation: none;
  }

  .preview-device-trigger__icon {
    animation: none;
  }
}
</style>
