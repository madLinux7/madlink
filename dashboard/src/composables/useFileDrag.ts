import { ref } from 'vue'

/** True while a file from outside the browser is dragged over the dashboard window. */
const isFileDragging = ref(false)
/** MIME type of the first dragged file; empty when the browser does not reveal it. */
const draggedType = ref('')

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
}

// A file drag from outside fires no dragend, and a move between two elements fires dragleave and
// dragenter together, so only a dragleave that nothing follows ends the drag.
function onDragLeave(event: DragEvent): void {
  if (!carriesFiles(event)) return
  clearTimeout(leaveTimer)
  leaveTimer = setTimeout(endDrag, LEAVE_DELAY_MS)
}

// The window listeners run in the bubble phase, after the handlers of a drop target.
function install(): void {
  if (installed) return
  installed = true
  window.addEventListener('dragenter', onDragEnterOrOver)
  window.addEventListener('dragover', onDragEnterOrOver)
  window.addEventListener('dragleave', onDragLeave)
  window.addEventListener('drop', endDrag)
}

/** Window-wide state of a file drag, shared by every caller. */
export function useFileDrag() {
  install()
  return { isFileDragging, draggedType }
}
