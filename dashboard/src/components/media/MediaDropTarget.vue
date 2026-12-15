<script setup lang="ts">
import { PhProhibit, PhUploadSimple } from '@phosphor-icons/vue'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import MadlinkLoadingSpinner from '@/components/ui/MadlinkLoadingSpinner.vue'
import type MediaPickerDialog from './MediaPickerDialog.vue'
import { carriesFiles, useFileDrag } from '@/composables/useFileDrag'
import { acceptsDraggedType } from '@/utils/mediaAccept'
import type { MediaKind } from '@/api/media'

const props = defineProps<{
  kind: MediaKind
  /** The field's media dialog: it says whether the field takes a file and uploads the dropped one. */
  picker: InstanceType<typeof MediaPickerDialog> | null
  /** Border radius of the wrapped preview, so that the outline follows its shape. */
  radius?: string
}>()

const { t } = useI18n()
const { isFileDragging, draggedType, usableTargetCount, modalOpen } = useFileDrag()
const over = ref(false)
let depth = 0

const usable = computed(() => (props.picker?.enabled && !props.picker.busy) ?? false)
const ready = computed(() => usable.value && !modalOpen.value)
const state = computed(() => {
  if (!ready.value || !isFileDragging.value) return 'idle'
  if (!over.value) return 'revealed'
  return acceptsDraggedType(props.kind, draggedType.value) ? 'over' : 'refused'
})
watch(
  usable,
  (value, _previous, onCleanup) => {
    if (!value) return
    usableTargetCount.value += 1
    onCleanup(() => (usableTargetCount.value -= 1))
  },
  { immediate: true },
)

// A drag that ends without a dragleave on this field must not leave it marked as hovered.
watch(isFileDragging, (dragging) => {
  if (dragging) return
  depth = 0
  over.value = false
})

function onEnter(event: DragEvent) {
  if (!carriesFiles(event)) return
  depth += 1
  over.value = true
}
function onLeave(event: DragEvent) {
  if (!carriesFiles(event)) return
  depth = Math.max(0, depth - 1)
  over.value = depth > 0
}
function onOver(event: DragEvent) {
  if (!ready.value || !carriesFiles(event) || !event.dataTransfer) return
  event.preventDefault()
  // A refused type stays droppable so that the drop can answer with the error toast.
  event.dataTransfer.dropEffect = 'copy'
}
function onDrop(event: DragEvent) {
  depth = 0
  over.value = false
  if (!ready.value || !carriesFiles(event)) return
  event.preventDefault()
  const file = event.dataTransfer?.files[0]
  if (file) props.picker?.dropFile(file)
}
</script>

<template>
  <div
    class="media-drop-target"
    :class="`media-drop-target--${state}`"
    :style="{ '--media-drop-radius': radius ?? 'var(--radius-sm)' }"
    @dragenter="onEnter"
    @dragover="onOver"
    @dragleave="onLeave"
    @drop="onDrop"
  >
    <slot />
    <template v-if="state !== 'idle'">
      <div
        class="media-drop-target__veil"
        aria-hidden="true"
      >
        <PhProhibit
          v-if="state === 'refused'"
          :size="22"
          weight="bold"
        />
        <PhUploadSimple
          v-else
          :size="22"
          weight="bold"
        />
      </div>
      <span
        v-if="state !== 'refused'"
        class="media-drop-target__label"
      >
        <span class="media-drop-target__label-full">{{
          t('media.drop_field', { kind: t(`media.kind.${kind}`) })
        }}</span>
        <span class="media-drop-target__label-short">{{ t('media.drop_here') }}</span>
      </span>
    </template>
    <div
      v-if="picker?.busy"
      class="media-drop-target__busy"
    >
      <MadlinkLoadingSpinner :label="t('common.saving')" />
    </div>
  </div>
</template>

<style scoped>
.media-drop-target {
  position: relative;
  display: flex;
  flex: none;
  max-inline-size: 100%;
  border-radius: var(--media-drop-radius);
  outline: 2px dashed transparent;
  outline-offset: 4px;
  transition:
    outline-color var(--transition),
    box-shadow var(--transition);
}

.media-drop-target--revealed {
  outline-color: color-mix(in oklch, var(--primary) 70%, transparent);
  animation: media-drop-target-pulse 1.4s ease-in-out infinite;
}

.media-drop-target--over {
  outline-style: solid;
  outline-color: var(--primary);
  box-shadow: 0 0 0 8px color-mix(in oklch, var(--primary) 16%, transparent);
}

.media-drop-target--refused {
  outline-style: solid;
  outline-color: var(--destructive);
  box-shadow: 0 0 0 8px color-mix(in oklch, var(--destructive) 14%, transparent);
}

.media-drop-target__veil,
.media-drop-target__busy {
  position: absolute;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: var(--media-drop-radius);
  pointer-events: none;
}

.media-drop-target__veil {
  color: var(--primary-foreground);
  background: color-mix(in oklch, var(--primary) 38%, transparent);
}

.media-drop-target--over .media-drop-target__veil {
  background: color-mix(in oklch, var(--primary) 72%, transparent);
}

.media-drop-target--refused .media-drop-target__veil {
  color: var(--destructive-foreground);
  background: color-mix(in oklch, var(--destructive) 62%, transparent);
}

.media-drop-target__busy {
  background: color-mix(in oklch, var(--card) 70%, transparent);
  --loading-spinner-size: 24px;
}

/* The label straddles the lower edge of the field, where the neighbouring controls leave room. */
.media-drop-target__label {
  position: absolute;
  top: 100%;
  left: -6px;
  z-index: 5;
  padding: 4px 8px;
  font-size: 12px;
  font-weight: 600;
  line-height: 1.3;
  white-space: nowrap;
  color: var(--primary-foreground);
  background: var(--primary);
  border-radius: 999px;
  box-shadow: var(--shadow-md);
  translate: 0 -50%;
  pointer-events: none;
}

.media-drop-target__label-short {
  display: none;
}

/* Below this width the buttons beside a field wrap and leave room for the short label only. */
@media (max-width: 480px) {
  .media-drop-target__label-full {
    display: none;
  }

  .media-drop-target__label-short {
    display: inline;
  }
}

@keyframes media-drop-target-pulse {
  0%,
  100% {
    outline-offset: 4px;
  }
  50% {
    outline-offset: 7px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .media-drop-target--revealed {
    animation: none;
  }
}
</style>
