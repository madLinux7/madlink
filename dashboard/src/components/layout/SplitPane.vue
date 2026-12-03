<script setup lang="ts">
import { ref, onMounted, onUnmounted } from 'vue'

const PREFERRED_LEFT_WIDTH_PX = 680
const MIN_PANE_WIDTH_PX = 280
const MAX_HANDLE_WIDTH_PX = 8

const containerRef = ref<HTMLElement | null>(null)
const rightPaneRef = ref<HTMLElement | null>(null)
const leftWidth = ref(PREFERRED_LEFT_WIDTH_PX)
const isDragging = ref(false)
const startX = ref(0)
const startWidth = ref(0)
const emit = defineEmits<{
  'right-resize': [size: { width: number; height: number }]
}>()

let containerResizeObserver: ResizeObserver | null = null
let rightPaneResizeObserver: ResizeObserver | null = null

function emitRightPaneSize(): void {
  if (!rightPaneRef.value) {
    return
  }

  const { width, height } = rightPaneRef.value.getBoundingClientRect()

  emit('right-resize', {
    width: Math.round(width),
    height: Math.round(height),
  })
}

function clampLeftWidth(width: number): number {
  if (!containerRef.value) {
    return PREFERRED_LEFT_WIDTH_PX
  }

  const maxLeftWidth = Math.max(
    MIN_PANE_WIDTH_PX,
    containerRef.value.offsetWidth - MIN_PANE_WIDTH_PX - MAX_HANDLE_WIDTH_PX,
  )

  return Math.min(Math.max(width, MIN_PANE_WIDTH_PX), maxLeftWidth)
}

function onDragStart(e: MouseEvent | TouchEvent) {
  isDragging.value = true
  const clientX = 'touches' in e ? e.touches[0].clientX : e.clientX
  startX.value = clientX
  startWidth.value = leftWidth.value
  e.preventDefault()
}

function onDragMove(e: MouseEvent | TouchEvent) {
  if (!isDragging.value || !containerRef.value) return
  const clientX = 'touches' in e ? e.touches[0].clientX : e.clientX
  const delta = clientX - startX.value
  leftWidth.value = clampLeftWidth(startWidth.value + delta)
}

function onDragEnd() {
  isDragging.value = false
}

onMounted(() => {
  leftWidth.value = clampLeftWidth(PREFERRED_LEFT_WIDTH_PX)
  if (containerRef.value) {
    containerResizeObserver = new ResizeObserver(() => {
      leftWidth.value = clampLeftWidth(leftWidth.value)
    })
    containerResizeObserver.observe(containerRef.value)
  }

  if (rightPaneRef.value) {
    rightPaneResizeObserver = new ResizeObserver(emitRightPaneSize)
    rightPaneResizeObserver.observe(rightPaneRef.value)
    emitRightPaneSize()
  }

  document.addEventListener('mousemove', onDragMove)
  document.addEventListener('mouseup', onDragEnd)
  document.addEventListener('touchmove', onDragMove)
  document.addEventListener('touchend', onDragEnd)
})

onUnmounted(() => {
  containerResizeObserver?.disconnect()
  rightPaneResizeObserver?.disconnect()
  document.removeEventListener('mousemove', onDragMove)
  document.removeEventListener('mouseup', onDragEnd)
  document.removeEventListener('touchmove', onDragMove)
  document.removeEventListener('touchend', onDragEnd)
})
</script>

<template>
  <div
    ref="containerRef"
    class="split-pane"
    :class="{ 'split-pane--dragging': isDragging }"
  >
    <div
      class="split-pane__left"
      :style="{ width: `${leftWidth}px` }"
    >
      <slot name="left" />
    </div>

    <div
      class="split-pane__handle"
      @mousedown="onDragStart"
      @touchstart="onDragStart"
    >
      <div class="split-pane__handle-grip" />
    </div>

    <div
      ref="rightPaneRef"
      class="split-pane__right"
    >
      <slot name="right" />
    </div>
  </div>
</template>

<style scoped>
.split-pane {
  display: flex;
  height: 100%;
  overflow: hidden;
}

.split-pane--dragging {
  user-select: none;
  cursor: col-resize;
}

/* iframes receive pointer events in their own document, outside this drag listener. */
.split-pane--dragging :deep(iframe) {
  pointer-events: none;
}

.split-pane__left {
  flex-shrink: 0;
  overflow: hidden;
  min-width: 320px;
}

.split-pane__handle {
  flex-shrink: 0;
  width: 6px;
  background: var(--muted);
  cursor: col-resize;
  display: flex;
  align-items: center;
  justify-content: center;
  transition: background var(--transition);
  position: relative;
}

.split-pane__handle::before {
  content: '';
  position: absolute;
  inset: 0;
  background: var(--primary);
  opacity: 0;
  transition: opacity var(--transition-smooth);
}

.split-pane__handle:hover::before {
  opacity: 1;
}

.split-pane__handle:hover {
  background: var(--secondary);
}

.split-pane__handle-grip {
  width: 2px;
  height: 32px;
  background: var(--muted-foreground);
  border-radius: 1px;
  transition:
    background var(--transition-smooth),
    height var(--transition-smooth);
  position: relative;
  z-index: 1;
}

.split-pane__handle:hover .split-pane__handle-grip {
  background: var(--primary-foreground);
}

.split-pane__right {
  flex: 1;
  overflow: hidden;
  min-width: 280px;
}
</style>
