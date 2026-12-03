<script setup lang="ts">
import { ref, watch, nextTick, onBeforeUnmount } from 'vue'
import { useI18n } from 'vue-i18n'
import Cropper from 'cropperjs'
import ErrorToast from '@/components/ui/ErrorToast.vue'
import {
  DialogRoot,
  DialogTrigger,
  DialogPortal,
  DialogOverlay,
  DialogContent,
  DialogTitle,
} from 'reka-ui'

const props = defineProps<{
  open: boolean
  src: string
  saving?: boolean
  freeRatio?: boolean
  hideOverlay?: boolean
}>()

const emit = defineEmits<{
  (e: 'update:open', value: boolean): void
  (e: 'crop', file: File): void
}>()

const { t } = useI18n()

const cropperContainer = ref<HTMLDivElement | null>(null)
let cropperInstance: Cropper | null = null
const internalOpen = ref(false)
const failed = ref(false)
const exporting = ref(false)
let sourceRevision = 0
const initialW = ref(0)
const initialH = ref(0)

const naturalScaleRatio = ref(1)

const minVisualPx = 200

const handleSelectionChange = (event: Event) => {
  const minVisualDimension = minVisualPx / naturalScaleRatio.value
  const { detail } = event as CustomEvent<{
    x: number
    y: number
    width: number
    height: number
  }>
  if (!detail) return

  const { x, y, width, height } = detail
  const canvasWidth = cropperContainer.value?.clientWidth || 0
  const canvasHeight = cropperContainer.value?.clientHeight || 0

  if (
    width < minVisualDimension ||
    height < minVisualDimension ||
    x < 0 ||
    y < 0 ||
    x + width > canvasWidth ||
    y + height > canvasHeight
  ) {
    event.preventDefault()
  }
}

watch(
  () => props.open,
  (isOpen) => {
    const requestRevision = ++sourceRevision
    if (isOpen) {
      if (!props.src) return
      const img = new Image()
      img.onload = () => {
        if (requestRevision !== sourceRevision || !props.open) return
        const ratio = img.naturalWidth / img.naturalHeight
        let maxWidth = Math.min(window.innerWidth * 0.9 - 32, 488)
        const maxHeight = 360

        let w = Math.round(maxWidth)
        let h = Math.round(w / ratio)
        if (h > maxHeight) {
          h = Math.round(maxHeight)
          w = Math.round(h * ratio)
        }

        initialW.value = w
        initialH.value = h
        internalOpen.value = true

        nextTick(() => {
          initCropper()
        })
      }
      img.onerror = () => {
        if (requestRevision !== sourceRevision) return
        failed.value = true
        emit('update:open', false)
      }
      img.src = props.src
    } else {
      internalOpen.value = false
      destroyCropper()
    }
  },
)

function initCropper() {
  destroyCropper()
  if (!cropperContainer.value || !props.src) return

  const image = new Image()
  image.onload = () => {
    if (!internalOpen.value || !cropperContainer.value) return

    const w = initialW.value
    const h = initialH.value

    const initWidth = props.freeRatio ? w : Math.min(w, h)
    const initHeight = props.freeRatio ? h : Math.min(w, h)
    const initX = props.freeRatio ? 0 : (w - initWidth) / 2
    const initY = props.freeRatio ? 0 : (h - initHeight) / 2

    // Save the ratio of natural size to visually rendered size so we can
    // export the crop at exactly the original image resolution.
    naturalScaleRatio.value = image.naturalWidth / w

    const aspectRatioAttr = props.freeRatio ? '' : 'aspect-ratio="1"'

    cropperInstance = new Cropper(image, {
      container: cropperContainer.value,
      template: `
        <cropper-canvas background style="display: block; width: 100%; height: 100%;">
          <cropper-image></cropper-image>
          <cropper-shade></cropper-shade>
          <cropper-handle action="move" plain></cropper-handle>
          <cropper-selection x="${initX}" y="${initY}" width="${initWidth}" height="${initHeight}" ${aspectRatioAttr} movable resizable>
            <cropper-grid role="grid" bordered covered></cropper-grid>
            <cropper-crosshair centered></cropper-crosshair>
            <cropper-handle action="move" theme-color="rgba(255, 255, 255, 0.35)"></cropper-handle>
            <cropper-handle action="n-resize"></cropper-handle>
            <cropper-handle action="e-resize"></cropper-handle>
            <cropper-handle action="s-resize"></cropper-handle>
            <cropper-handle action="w-resize"></cropper-handle>
            <cropper-handle action="ne-resize"></cropper-handle>
            <cropper-handle action="nw-resize"></cropper-handle>
            <cropper-handle action="se-resize"></cropper-handle>
            <cropper-handle action="sw-resize"></cropper-handle>
          </cropper-selection>
        </cropper-canvas>
      `,
    })

    const cropperImage = cropperInstance.getCropperImage()
    if (cropperImage) {
      const centerImage = () => {
        cropperImage.setAttribute('translatable', '')
        cropperImage.setAttribute('scalable', '')
        cropperImage.$center('cover')
        cropperImage.removeAttribute('translatable')
        cropperImage.removeAttribute('scalable')
      }

      let start = performance.now()
      const animate = (time: number) => {
        centerImage()
        if (time - start < 400) {
          requestAnimationFrame(animate)
        }
      }
      requestAnimationFrame(animate)
    }

    // Enforce a minimum crop size of minVisualPx intrinsic pixels
    cropperContainer.value.addEventListener('change', handleSelectionChange)
  }
  image.src = props.src
  image.alt = 'Crop source'
}

function destroyCropper() {
  if (cropperContainer.value) {
    cropperContainer.value.removeEventListener('change', handleSelectionChange)
  }
  if (cropperInstance) {
    cropperInstance.destroy()
    cropperInstance = null
  }
}

onBeforeUnmount(() => {
  sourceRevision += 1
  destroyCropper()
})

async function confirmCrop() {
  if (!cropperInstance || exporting.value || props.saving) return
  const exportScaleRatio = naturalScaleRatio.value
  const exportRevision = sourceRevision
  exporting.value = true
  try {
    const selection = cropperInstance.getCropperSelection()
    if (!selection) return

    // 1. Get the canvas at the visual (rendered) resolution
    let canvas = await selection.$toCanvas()

    // 2. Calculate the actual natural intrinsic resolution of the crop
    const naturalCropWidth = canvas.width * exportScaleRatio
    const naturalCropHeight = canvas.height * exportScaleRatio

    const exportWidth = Math.max(1, Math.round(naturalCropWidth))
    const exportHeight = Math.max(1, Math.round(naturalCropHeight))

    // 5. Export from the original image pixels at the exact target dimensions
    canvas = await selection.$toCanvas({ width: exportWidth, height: exportHeight })

    const blob = await new Promise<Blob | null>((resolve) => {
      canvas.toBlob((b) => resolve(b), 'image/png')
    })
    if (!blob) throw new Error('Crop export failed')

    const file = new File([blob], 'image.png', { type: 'image/png' })
    if (exportRevision !== sourceRevision || !props.open) return
    emit('crop', file)
  } catch {
    if (exportRevision === sourceRevision && props.open) failed.value = true
  } finally {
    exporting.value = false
  }
}

function close() {
  emit('update:open', false)
}
</script>

<template>
  <DialogRoot
    :open="internalOpen"
    @update:open="
      (val) => {
        if (!val) emit('update:open', false)
      }
    "
  >
    <DialogTrigger style="display: none" />
    <DialogPortal>
      <DialogOverlay
        v-if="!hideOverlay"
        class="dialog-overlay crop-dialog-overlay"
      />
      <DialogContent
        class="dialog-content crop-dialog-content"
        :aria-describedby="undefined"
      >
        <div class="crop-dialog">
          <div class="crop-dialog__header">
            <DialogTitle>
              {{ t('common.crop_photo') }}
            </DialogTitle>
          </div>

          <div
            ref="cropperContainer"
            class="crop-dialog__canvas"
            :style="{ width: initialW + 'px', height: initialH + 'px' }"
          />

          <div class="crop-dialog__actions">
            <button
              class="btn btn-secondary"
              @click="close"
            >
              {{ t('common.cancel') }}
            </button>
            <button
              class="btn btn-primary"
              :disabled="saving || exporting"
              @click="confirmCrop"
            >
              {{ saving ? t('common.saving') : t('common.confirm') }}
            </button>
          </div>
        </div>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
  <ErrorToast
    v-model:open="failed"
    :msg="t('media.crop_failed')"
  />
</template>

<style scoped>
.crop-dialog-overlay {
  z-index: 202;
}

.crop-dialog-content {
  z-index: 203;
  max-width: 520px;
  overflow: hidden;
}

.crop-dialog__header {
  font-weight: 600;
  margin-bottom: 16px;
}

.crop-dialog__canvas {
  margin: 0 auto;
  background: #000;
}

.crop-dialog__canvas :deep(cropper-canvas) {
  width: 100%;
  height: 100%;
  min-width: 0;
  min-height: 0;
  will-change: transform;
}

.crop-dialog__actions {
  display: flex;
  margin-top: 16px;
  justify-content: flex-end;
  gap: 8px;
}
</style>
