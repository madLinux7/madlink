import { ref, watch } from 'vue'

/** True while a file from outside the browser is dragged over the dashboard window. */
const isFileDragging = ref(false)
/** MIME type of the first dragged file; empty when the browser does not reveal it. */
const draggedType = ref('')
/** Number of upload fields that would take a drop right now. */
const usableTargetCount = ref(0)
/** True while a modal layer covers the page; refreshed by every drag event. */
const modalOpen = ref(false)

const LEAVE_DELAY_MS = 300
let leaveTimer: ReturnType<typeof setTimeout> | undefined
let installed = false

export function carriesFiles(event: DragEvent): boolean {
  return event.dataTransfer?.types.includes('Files') ?? false
}

function endDrag(): void {
  clearTimeout(leaveTimer)
  isFileDragging.value = false
  draggedType.value = ''
}

function onDragEnterOrOver(event: DragEvent): void {
  if (!carriesFiles(event)) return
  clearTimeout(leaveTimer)
  isFileDragging.value = true
  draggedType.value = event.dataTransfer?.items[0]?.type ?? ''
  // Reka switches the body's pointer events off while a modal dialog or menu is open.
  modalOpen.value = document.body.style.pointerEvents === 'none'
  // Where no drop target claimed the drag, the cursor must not promise a drop.
  if (event.type === 'dragover' && !event.defaultPrevented && event.dataTransfer) {
    event.preventDefault()
    event.dataTransfer.dropEffect = 'none'
  }
}

// A file drag from outside fires no dragend, and a move between two elements fires dragleave and
// dragenter together, so only a dragleave that nothing follows ends the drag.
function onDragLeave(event: DragEvent): void {
  if (!carriesFiles(event)) return
  clearTimeout(leaveTimer)
  leaveTimer = setTimeout(endDrag, LEAVE_DELAY_MS)
}

// Cancelling keeps the browser from opening a file dropped beside every target.
function onDrop(event: DragEvent): void {
  if (carriesFiles(event)) event.preventDefault()
  endDrag()
}

// The window listeners run in the bubble phase, after the handlers of a drop target.
function install(): void {
  if (installed) return
  installed = true
  window.addEventListener('dragenter', onDragEnterOrOver)
  window.addEventListener('dragover', onDragEnterOrOver)
  window.addEventListener('dragleave', onDragLeave)
  window.addEventListener('drop', onDrop)
}

/** Window-wide state of a file drag, shared by every caller. */
export function useFileDrag() {
  install()
  return { isFileDragging, draggedType, usableTargetCount, modalOpen }
}

/**
 * Hover state and drag handlers of one drop area, bound with `v-on`. `ready` says whether the area
 * takes a file right now; while it does not, the window guard above refuses the drag.
 */
export function useFileDropArea(ready: () => boolean, onFile: (file: File) => void) {
  const over = ref(false)
  let depth = 0

  // A drag that ends without a dragleave on the area must not leave it marked as hovered.
  watch(isFileDragging, (dragging) => {
    if (dragging) return
    depth = 0
    over.value = false
  })

  const handlers = {
    dragenter(event: DragEvent) {
      if (!carriesFiles(event)) return
      depth += 1
      over.value = true
    },
    dragleave(event: DragEvent) {
      if (!carriesFiles(event)) return
      depth = Math.max(0, depth - 1)
      over.value = depth > 0
    },
    dragover(event: DragEvent) {
      if (!ready() || !carriesFiles(event) || !event.dataTransfer) return
      event.preventDefault()
      // A refused type stays droppable so that the drop can answer with the error toast.
      event.dataTransfer.dropEffect = 'copy'
    },
    drop(event: DragEvent) {
      depth = 0
      over.value = false
      if (!ready() || !carriesFiles(event)) return
      event.preventDefault()
      const file = event.dataTransfer?.files[0]
      if (file) onFile(file)
    },
  }

  return { over, handlers }
}
