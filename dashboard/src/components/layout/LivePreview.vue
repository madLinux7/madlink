<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { PagePreviewDevice, PagePreviewDeviceCategory, PagePreviewMode } from '@/types'
import { usePagePreviewBridge } from '@/composables/usePagePreviewBridge'
import MadlinkLoadingSpinner from '@/components/ui/MadlinkLoadingSpinner.vue'
import { DEFAULT_PAGE_PREVIEW_DEVICE_ID, getPagePreviewDevice } from '@/utils/previewDevices'

const props = withDefaults(
  defineProps<{
    src: string
    mode?: PagePreviewMode
    device?: PagePreviewDevice
  }>(),
  {
    mode: 'mobile',
  },
)

const FRAME_BORDER_WIDTH = 8
const emit = defineEmits<{ 'link-click': [key: string]; 'avatar-click': [] }>()
const PREVIEW_HORIZONTAL_PADDING = 48
const PREVIEW_VERTICAL_PADDING = 88
const MOBILE_POSITION_DELAY_MS = 240

const { t } = useI18n()

const iframeSrc = ref(props.src)
const iframeElement = ref<HTMLIFrameElement | null>(null)
const livePreviewElement = ref<HTMLElement | null>(null)
const previewScale = ref(1)
const { isPreviewRefreshing } = usePagePreviewBridge(
  iframeElement,
  (key) => emit('link-click', key),
  () => emit('avatar-click'),
)
const isMobilePositioned = ref(props.mode === 'mobile')
let resizeObserver: ResizeObserver | null = null
let modeChangeToken = 0

const activeDevice = computed(
  () => props.device ?? getPagePreviewDevice(DEFAULT_PAGE_PREVIEW_DEVICE_ID),
)

const deviceFrameRadius = computed(() => {
  const radii: Record<PagePreviewDeviceCategory, { frame: number; screen: number }> = {
    phone: { frame: 44, screen: 36 },
    tablet: { frame: 30, screen: 22 },
    foldable: { frame: 24, screen: 16 },
    smart_display: { frame: 22, screen: 14 },
  }

  return radii[activeDevice.value.category]
})

const frameStyle = computed(() => ({
  '--preview-device-width': `${activeDevice.value.width + FRAME_BORDER_WIDTH * 2}px`,
  '--preview-device-height': `${activeDevice.value.height + FRAME_BORDER_WIDTH * 2}px`,
  '--preview-device-scale': previewScale.value.toString(),
  '--preview-frame-radius': `${deviceFrameRadius.value.frame}px`,
  '--preview-screen-radius': `${deviceFrameRadius.value.screen}px`,
}))

function updatePreviewScale(): void {
  if (!livePreviewElement.value || props.mode === 'full') {
    previewScale.value = 1
    return
  }

  const frameWidth = activeDevice.value.width + FRAME_BORDER_WIDTH * 2
  const frameHeight = activeDevice.value.height + FRAME_BORDER_WIDTH * 2
  const availableWidth = Math.max(
    1,
    livePreviewElement.value.clientWidth - PREVIEW_HORIZONTAL_PADDING,
  )
  const availableHeight = Math.max(
    1,
    livePreviewElement.value.clientHeight - PREVIEW_VERTICAL_PADDING,
  )

  previewScale.value = Math.min(1, availableWidth / frameWidth, availableHeight / frameHeight)
}

function waitForPreviewPaint(): Promise<void> {
  return new Promise((resolve) => {
    requestAnimationFrame(() => {
      requestAnimationFrame(() => resolve())
    })
  })
}

function waitForDuration(duration: number): Promise<void> {
  return new Promise((resolve) => {
    setTimeout(resolve, duration)
  })
}

watch(
  () => props.src,
  (val) => {
    iframeSrc.value = val
  },
)

watch(
  () => props.mode,
  async (mode) => {
    const token = ++modeChangeToken

    if (mode !== 'mobile') {
      isMobilePositioned.value = false
      return
    }

    isMobilePositioned.value = false

    await nextTick()
    await waitForPreviewPaint()
    await waitForDuration(MOBILE_POSITION_DELAY_MS)

    if (token !== modeChangeToken || props.mode !== 'mobile') return

    isMobilePositioned.value = true
  },
)

watch([() => props.mode, activeDevice], () => {
  void nextTick(updatePreviewScale)
})

onMounted(() => {
  resizeObserver = new ResizeObserver(updatePreviewScale)

  if (livePreviewElement.value) {
    resizeObserver.observe(livePreviewElement.value)
  }

  updatePreviewScale()
})

onUnmounted(() => {
  modeChangeToken += 1
  resizeObserver?.disconnect()
})
</script>

<template>
  <div
    ref="livePreviewElement"
    class="live-preview"
    :class="{ 'live-preview--full': props.mode === 'full' }"
  >
    <div
      class="phone-frame"
      :class="{
        'phone-frame--mobile': props.mode === 'mobile' && isMobilePositioned,
        'phone-frame--full': props.mode === 'full',
      }"
      :style="frameStyle"
    >
      <div
        class="phone-frame__notch"
        :class="{
          'phone-frame__notch--hidden': props.mode === 'full' || activeDevice.category !== 'phone',
        }"
      />
      <div class="phone-frame__screen">
        <iframe
          v-if="iframeSrc"
          ref="iframeElement"
          :src="iframeSrc"
          :title="t('nav.preview')"
          class="phone-frame__iframe"
        />
        <div
          v-else
          class="phone-frame__placeholder"
        />
        <Transition name="preview-refresh">
          <div
            v-if="isPreviewRefreshing"
            class="preview-render-backdrop madlink-backdrop"
            role="status"
          >
            <MadlinkLoadingSpinner :label="t('common.loading')" />
          </div>
        </Transition>
      </div>
    </div>
  </div>
</template>

<style scoped>
.live-preview {
  width: 100%;
  height: 100%;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 64px 24px 24px;
  overflow: hidden;
  transition: padding var(--transition-smooth);
}

.live-preview--full {
  padding: 0;
}

.phone-frame {
  position: relative;
  width: var(--preview-device-width);
  height: var(--preview-device-height);
  background: #111;
  border-radius: var(--preview-frame-radius);
  border: 8px solid #2a2a2a;
  box-shadow:
    0 0 0 2px #1a1a1a,
    0 20px 60px rgba(0, 0, 0, 0.6);
  overflow: hidden;
  isolation: isolate;
  flex-shrink: 0;
  transform: scale(var(--preview-device-scale));
  transform-origin: center;
  transition:
    width var(--transition-smooth),
    height var(--transition-smooth),
    transform var(--transition-smooth),
    border-width var(--transition-smooth),
    border-radius var(--transition-smooth),
    box-shadow var(--transition-smooth);
}

.phone-frame:not(.phone-frame--full):hover {
  box-shadow:
    0 0 0 2px #1a1a1a,
    0 24px 68px rgba(0, 0, 0, 0.68);
}

.phone-frame--full {
  position: relative;
  width: 100%;
  height: 100%;
  border-width: 0;
  border-radius: 0;
  box-shadow: none;
  transform: none;
}

.phone-frame--mobile {
  position: fixed;
}

.phone-frame__notch {
  position: absolute;
  top: 0;
  left: 50%;
  transform: translateX(-50%);
  width: 100px;
  height: 28px;
  background: #111;
  border-bottom-left-radius: 16px;
  border-bottom-right-radius: 16px;
  z-index: 10;
  opacity: 1;
  transition: opacity var(--transition);
}

.phone-frame__notch--hidden {
  opacity: 0;
}

.phone-frame__screen {
  position: absolute;
  inset: 0;
  overflow: hidden;
  contain: paint;
  border-radius: var(--preview-screen-radius);
  transition: border-radius var(--transition-smooth);
}

.phone-frame--full .phone-frame__screen {
  border-radius: 0;
}

.phone-frame__iframe {
  width: 100%;
  height: 100%;
  border: none;
  border-radius: var(--preview-screen-radius);
  clip-path: inset(0 round var(--preview-screen-radius));
  background: #0c0c0c;
}

.phone-frame--full .phone-frame__iframe {
  border-radius: 0;
  clip-path: inset(0);
}

.preview-render-backdrop {
  position: absolute;
  inset: 0;
  z-index: 20;
  overflow: hidden;
  border-radius: inherit;
  clip-path: inset(0 round var(--preview-screen-radius));
  display: flex;
  align-items: center;
  justify-content: center;
}

.phone-frame__placeholder {
  width: 100%;
  height: 100%;
  background: #111;
}

@media (prefers-reduced-motion: reduce) {
  .live-preview,
  .phone-frame,
  .phone-frame__notch,
  .phone-frame__screen {
    transition: none;
  }
}
</style>
