<script setup lang="ts">
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { PhCaretLeft, PhCaretRight } from '@phosphor-icons/vue'
import type { PresentationImage } from '@/api/themeMarketplace'

const props = defineProps<{ images: readonly PresentationImage[] }>()
const { t } = useI18n()
const dragging = ref(false)
const dragOffset = ref(0)
const failed = ref<Set<string>>(new Set())
let gesture: { id: number; x: number; y: number; width: number } | null = null
const active = ref(0)
watch(
  () => props.images,
  () => {
    active.value = 0
    failed.value = new Set()
    cancelSwipe()
  },
)
function navigate(direction: number): void {
  active.value = Math.max(0, Math.min(props.images.length - 1, active.value + direction))
}
function startSwipe(event: PointerEvent): void {
  if (!event.isPrimary || event.button !== 0 || props.images.length < 2) return
  const viewport = event.currentTarget as HTMLElement
  gesture = { id: event.pointerId, x: event.clientX, y: event.clientY, width: viewport.clientWidth }
  viewport.setPointerCapture(event.pointerId)
  dragging.value = true
}
function moveSwipe(event: PointerEvent): void {
  if (!gesture || gesture.id !== event.pointerId) return
  const delta = event.clientX - gesture.x
  const atEdge =
    (active.value === 0 && delta > 0) || (active.value === props.images.length - 1 && delta < 0)
  dragOffset.value = Math.max(-gesture.width, Math.min(gesture.width, delta)) * (atEdge ? 0.2 : 1)
}
function finishSwipe(event: PointerEvent): void {
  if (!gesture || gesture.id !== event.pointerId) return
  const deltaX = event.clientX - gesture.x
  const deltaY = event.clientY - gesture.y
  if (
    Math.abs(deltaX) >= Math.min(60, gesture.width * 0.15) &&
    Math.abs(deltaX) > Math.abs(deltaY)
  ) {
    navigate(deltaX < 0 ? 1 : -1)
  }
  cancelSwipe()
}
function cancelSwipe(): void {
  gesture = null
  dragging.value = false
  dragOffset.value = 0
}
</script>

<template>
  <section
    v-if="images.length"
    class="theme-gallery"
    :aria-label="t('marketplace.gallery_title')"
  >
    <div
      class="gallery-viewport"
      tabindex="0"
      :aria-label="t('marketplace.gallery_title')"
      @pointerdown="startSwipe"
      @pointermove="moveSwipe"
      @pointerup="finishSwipe"
      @pointercancel="cancelSwipe"
      @lostpointercapture="cancelSwipe"
      @keydown.left.prevent="navigate(-1)"
      @keydown.right.prevent="navigate(1)"
    >
      <div
        class="gallery-track"
        :class="{ 'is-dragging': dragging }"
        :style="{ transform: `translateX(calc(${-active * 100}% + ${dragOffset}px))` }"
      >
        <figure
          v-for="(image, index) in images"
          :key="image.path"
          class="gallery-slide"
          :aria-hidden="index !== active"
        >
          <p
            v-if="failed.has(image.path)"
            class="image-error"
            role="status"
          >
            {{ t('marketplace.image_failed', { alt: image.alt }) }}
          </p>
          <img
            v-else
            :src="image.url"
            :alt="image.alt"
            draggable="false"
            @error="failed.add(image.path)"
          />
        </figure>
      </div>
    </div>
    <div
      v-if="images.length > 1"
      class="gallery-navigation"
    >
      <span
        class="gallery-count"
        aria-live="polite"
        aria-atomic="true"
        >{{ active + 1 }} / {{ images.length }}</span
      >
      <div class="tag-arrows">
        <button
          type="button"
          class="gallery-previous"
          :disabled="active === 0"
          :aria-label="t('marketplace.gallery_previous')"
          @click="navigate(-1)"
        >
          <PhCaretLeft
            :size="18"
            aria-hidden="true"
          />
        </button>
        <button
          type="button"
          class="gallery-next"
          :disabled="active === images.length - 1"
          :aria-label="t('marketplace.gallery_next')"
          @click="navigate(1)"
        >
          <PhCaretRight
            :size="18"
            aria-hidden="true"
          />
        </button>
      </div>
    </div>
  </section>
</template>

<style scoped>
.theme-gallery {
  position: relative;
  min-width: 0;
}
.gallery-viewport {
  width: 100%;
  height: clamp(240px, 45dvh, 480px);
  overflow: hidden;
  touch-action: pan-y pinch-zoom;
  border-radius: var(--radius-md);
  background: var(--secondary);
}
.gallery-track {
  display: flex;
  width: 100%;
  height: 100%;
  transition: transform 280ms cubic-bezier(0.22, 0.61, 0.36, 1);
}
.gallery-track.is-dragging {
  transition: none;
}
.gallery-slide {
  flex: 0 0 100%;
  min-width: 0;
  height: 100%;
  margin: 0;
}
.image-error {
  padding: 2rem;
  color: var(--muted-foreground);
}
.gallery-slide img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: contain;
  user-select: none;
}
.gallery-count {
  position: absolute;
  right: 0.857143rem;
  bottom: 0.857143rem;
  padding: 0.428571rem 0.571429rem;
  border: 1px solid var(--border);
  border-radius: 0.571429rem;
  background: var(--secondary);
  color: var(--secondary-foreground);
  font: 0.928571rem var(--font-mono);
  pointer-events: none;
}
.tag-arrows button {
  position: absolute;
  top: 50%;
  transform: translateY(-50%);
  display: grid;
  place-content: center;
  min-width: 3.143rem;
  min-height: 3.143rem;
  border: 1px solid var(--border);
  border-radius: 0.571429rem;
  background: var(--secondary);
  color: var(--secondary-foreground);
  opacity: 0.8;
  cursor: pointer;
}
.gallery-previous {
  left: 0.857143rem;
}
.gallery-next {
  right: 0.857143rem;
}
.tag-arrows button:hover:not(:disabled),
.tag-arrows button:focus-visible {
  opacity: 1;
}
.tag-arrows button:disabled {
  opacity: 0.35;
  cursor: default;
}
.gallery-viewport:focus-visible,
.tag-arrows button:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 2px;
}
@media (prefers-reduced-motion: reduce) {
  .gallery-track {
    transition: none;
  }
}
</style>
