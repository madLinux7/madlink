<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { PhUploadSimple } from '@phosphor-icons/vue'
import {
  DialogRoot,
  DialogTrigger,
  DialogPortal,
  DialogOverlay,
  DialogContent,
  DialogTitle,
  DialogDescription,
} from 'reka-ui'
import DialogCloseButton from '@/components/ui/DialogCloseButton.vue'
import DisabledReasonTooltip from '@/components/ui/DisabledReasonTooltip.vue'
import ImageCropperDialog from '@/components/common/ImageCropperDialog.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
import SuccessToast from '@/components/ui/SuccessToast.vue'
import MediaSearchField from './MediaSearchField.vue'
import MediaPickerGallery from './MediaPickerGallery.vue'
import { useMediaPicker } from '@/composables/useMediaPicker'
import { carriesFiles, useFileDrag } from '@/composables/useFileDrag'
import { acceptsDraggedType, mediaAccept } from '@/utils/mediaAccept'
import { usePageStore } from '@/stores/page'
import { usePageDraftStore } from '@/stores/pageDraft'
import { prepareImageSource, stageMedia } from '@/api/page'
import {
  reserveMedia,
  releaseMediaReservation,
  type MediaKind,
  type StagedMedia,
} from '@/api/media'
import { apiErrorMessage } from '@/api/apiError'
import { quotaErrorMessage } from '@/api/quotaError'

const props = defineProps<{ kind: MediaKind }>()
const emit = defineEmits<{ selected: [media: StagedMedia] }>()
const { t } = useI18n()
const pages = usePageStore()
const draft = usePageDraftStore()
const open = ref(false)
const busy = ref(false)
const errorOpen = ref(false)
const errorMessage = ref('')
const successOpen = ref(false)
const fileInput = ref<HTMLInputElement | null>(null)
const uploadFile = ref<File | null>(null)
const uploadUrl = ref('')
const cropperSrc = ref('')
const cropperName = ref('')
const cropperOpen = ref(false)
let sourceRevision = 0
let preparedSource: { slug: string; key: string } | null = null
let disposed = false
function releaseSource() {
  const source = preparedSource
  preparedSource = null
  if (source) void releaseMediaReservation(source.slug, source.key).catch(() => {})
}
const canWrite = computed(() => pages.page?.permissions.media.write ?? false)
const enabled = computed(() => canWrite.value && draft.uploadCount === 0 && !draft.saving)
const occupied = computed(() => busy.value || cropperOpen.value)
const accepted = computed(() => mediaAccept[props.kind])
const { query, search, items, selected, loading, failed, pagination, load } = useMediaPicker(
  open,
  () => pages.page?.slug,
  () => props.kind,
)
const rasterSelected = computed(
  () => selected.value && accepted.value.cropSource.includes(selected.value.mime_type),
)
const needsCrop = computed(() => props.kind === 'profile-image')

function clearUpload() {
  sourceRevision += 1
  releaseSource()
  if (uploadUrl.value.startsWith('blob:')) URL.revokeObjectURL(uploadUrl.value)
  uploadUrl.value = ''
  uploadFile.value = null
}
watch(open, (value) => {
  if (!value) {
    clearUpload()
    cropperOpen.value = false
  }
})
watch(
  () => pages.page?.slug,
  () => {
    clearUpload()
    cropperOpen.value = false
    open.value = false
  },
)
onBeforeUnmount(() => {
  disposed = true
  clearUpload()
})
function changeCropperOpen(value: boolean) {
  cropperOpen.value = value
  if (!value && !busy.value) clearUpload()
}
function showError(error: unknown) {
  errorMessage.value =
    quotaErrorMessage(error) ?? apiErrorMessage(error) ?? t('media.picker_failed')
  errorOpen.value = true
}
async function apply(operation: (slug: string) => Promise<StagedMedia>) {
  const slug = pages.page?.slug
  if (!slug || busy.value || !canWrite.value) return
  const revision = sourceRevision
  const wasOpen = open.value
  busy.value = true
  draft.beginUpload()
  try {
    const staged = await operation(slug)
    if (
      disposed ||
      open.value !== wasOpen ||
      sourceRevision !== revision ||
      pages.page?.slug !== slug
    ) {
      await releaseMediaReservation(slug, staged.key)
      return
    }
    emit('selected', staged)
    draft.trackMediaReservation(slug, staged.key)
    open.value = false
    successOpen.value = true
  } catch (error) {
    showError(error)
  } finally {
    busy.value = false
    draft.endUpload()
    // A file handed over while the dialog is closed gets no close that clears it.
    if (!open.value) clearUpload()
  }
}
function useSelected() {
  const item = selected.value
  if (item?.can_reuse) void apply((slug) => reserveMedia(slug, props.kind, item.id))
}
function onFile(event: Event) {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (file) void takeFile(file)
}
/** The one path for a chosen, dropped or handed-over file: type check, then prepare, crop or upload. */
async function takeFile(file: File) {
  if (!canWrite.value || occupied.value) return
  if (!accepted.value.types.includes(file.type)) {
    errorMessage.value = t('media.unsupported_type')
    errorOpen.value = true
    return
  }
  // Without the open dialog there is no preview to confirm, so the upload follows at once.
  const handedOver = !open.value
  clearUpload()
  selected.value = null
  if (accepted.value.cropSource.includes(file.type)) {
    const prepared = await prepare(file)
    if (!prepared) return
  } else {
    uploadFile.value = file
    uploadUrl.value = URL.createObjectURL(file)
  }
  if (needsCrop.value) openCrop(uploadUrl.value)
  else if (handedOver) useUpload()
}
/** Takes a file dropped on the dialog's field and runs it like a chosen file, without opening the dialog. */
function dropFile(file: File) {
  if (enabled.value) void takeFile(file)
}
defineExpose({
  dropFile,
  /** Whether choosing media is possible at all: media write and no upload or save in the draft. */
  enabled,
  /** Whether an upload or crop of this dialog is running. */
  busy: occupied,
})

const { isFileDragging, draggedType } = useFileDrag()
const zoneOver = ref(false)
let zoneDepth = 0
const zoneReady = computed(() => canWrite.value && !occupied.value)
const zoneState = computed(() => {
  if (!zoneReady.value || !isFileDragging.value) return 'idle'
  if (!acceptsDraggedType(props.kind, draggedType.value)) return 'refused'
  return zoneOver.value ? 'over' : 'revealed'
})
function zoneEnter(event: DragEvent) {
  if (!carriesFiles(event)) return
  zoneDepth += 1
  zoneOver.value = true
}
function zoneLeave(event: DragEvent) {
  if (!carriesFiles(event)) return
  zoneDepth = Math.max(0, zoneDepth - 1)
  zoneOver.value = zoneDepth > 0
}
function zoneDragOver(event: DragEvent) {
  if (!carriesFiles(event) || !event.dataTransfer) return
  event.preventDefault()
  // A refused type stays droppable so that the drop can answer with the error toast.
  event.dataTransfer.dropEffect = zoneReady.value ? 'copy' : 'none'
}
function zoneDrop(event: DragEvent) {
  zoneDepth = 0
  zoneOver.value = false
  if (!carriesFiles(event)) return
  event.preventDefault()
  const file = event.dataTransfer?.files[0]
  if (file) void takeFile(file)
}
async function prepare(file: File): Promise<boolean> {
  const slug = pages.page?.slug
  if (!slug) return false
  const revision = sourceRevision
  const wasOpen = open.value
  busy.value = true
  draft.beginUpload()
  try {
    const source = await prepareImageSource(slug, file)
    if (
      disposed ||
      revision !== sourceRevision ||
      pages.page?.slug !== slug ||
      open.value !== wasOpen
    ) {
      await releaseMediaReservation(slug, source.key)
      return false
    }
    releaseSource()
    preparedSource = { slug, key: source.key }
    uploadFile.value = file
    uploadUrl.value = source.url
    return true
  } catch (error) {
    if (!disposed && revision === sourceRevision) showError(error)
    return false
  } finally {
    busy.value = false
    draft.endUpload()
  }
}
function openCrop(src: string) {
  const filename = uploadFile.value?.name ?? ''
  const lastDot = filename.lastIndexOf('.')
  cropperName.value =
    selected.value?.display_name ?? (lastDot > 0 ? filename.slice(0, lastDot) : filename)
  cropperSrc.value = src
  cropperOpen.value = true
}
async function startCrop(src: string) {
  if (busy.value) return
  if (preparedSource && src === uploadUrl.value) {
    openCrop(src)
    return
  }
  const item = selected.value
  if (!item) return
  clearUpload()
  const revision = sourceRevision
  const slug = pages.page?.slug
  busy.value = true
  try {
    const response = await fetch(src, { credentials: 'same-origin' })
    if (!response.ok) throw new Error('Unable to load image')
    const blob = await response.blob()
    if (disposed || revision !== sourceRevision || pages.page?.slug !== slug || !open.value) return
    const file = new File([blob], item.display_name, { type: item.mime_type })
    if (await prepare(file)) openCrop(uploadUrl.value)
  } catch (error) {
    if (!disposed && revision === sourceRevision) showError(error)
  } finally {
    busy.value = false
  }
}
function upload(file: File | string, originalName?: string) {
  if (!canWrite.value) return
  cropperOpen.value = false
  void apply((slug) => stageMedia(slug, props.kind, file, originalName))
}
function useUpload() {
  if (preparedSource) upload(preparedSource.key)
  else if (uploadFile.value) upload(uploadFile.value)
}
function changeOpen(value: boolean) {
  if (!busy.value) open.value = value
}
</script>
<template>
  <DialogRoot
    :open="open"
    @update:open="changeOpen"
  >
    <DisabledReasonTooltip :reason="canWrite ? null : t('media.assign_requires_write')">
      <DialogTrigger
        class="btn btn-secondary"
        :disabled="!enabled"
        >{{ t('media.choose') }}</DialogTrigger
      >
    </DisabledReasonTooltip>
    <DialogPortal>
      <DialogOverlay
        class="dialog-overlay"
        :class="{ 'media-picker__overlay--cropping': cropperOpen }"
      />
      <Transition name="collapse">
        <DialogContent
          v-if="open"
          class="dialog-content media-picker"
          @escape-key-down="
            (event) => {
              if (busy) event.preventDefault()
            }
          "
          @pointer-down-outside="
            (event) => {
              if (busy) event.preventDefault()
            }
          "
        >
          <div class="media-picker__header">
            <div>
              <DialogTitle>{{
                t('media.choose_kind', { kind: t(`media.kind.${kind}`) })
              }}</DialogTitle>
              <DialogDescription>{{ t('media.picker_help') }}</DialogDescription>
            </div>
            <DialogCloseButton
              :disabled="busy"
              @click="changeOpen(false)"
            />
          </div>
          <div
            class="media-picker__upload"
            :class="[
              `media-picker__upload--${zoneState}`,
              { 'media-picker__upload--zone': canWrite },
            ]"
            @dragenter="zoneEnter"
            @dragover="zoneDragOver"
            @dragleave="zoneLeave"
            @drop="zoneDrop"
          >
            <template v-if="canWrite">
              <PhUploadSimple
                :size="24"
                weight="bold"
                aria-hidden="true"
              />
              <span class="media-picker__zone-text">{{
                zoneState === 'refused'
                  ? t('media.drop_unsupported')
                  : zoneState === 'over'
                    ? t('media.drop_release')
                    : t('media.drop_zone')
              }}</span>
              <button
                class="btn btn-secondary"
                :disabled="busy"
                @click="fileInput?.click()"
              >
                {{ t('media.upload_new') }}
              </button>
            </template>
            <span
              v-else
              class="media-picker__hint"
              >{{ t('media.upload_requires_write') }}</span
            >
            <input
              ref="fileInput"
              type="file"
              :accept="accepted.types.join(',')"
              hidden
              @change="onFile"
            />
          </div>
          <Transition name="collapse">
            <div
              v-if="uploadFile"
              class="media-picker__upload-preview"
            >
              <video
                v-if="uploadFile.type.startsWith('video/')"
                :src="uploadUrl"
                controls
                playsinline
              />
              <img
                v-else
                :src="uploadUrl"
                :alt="uploadFile.name"
              />
              <span>{{ uploadFile.name }}</span>
              <button
                v-if="!needsCrop"
                class="btn btn-primary"
                :disabled="busy"
                @click="useUpload"
              >
                {{ t('media.use_upload') }}
              </button>
              <button
                v-if="accepted.cropSource.includes(uploadFile.type)"
                class="btn btn-secondary"
                :disabled="busy"
                @click="startCrop(uploadUrl)"
              >
                {{ t('media.crop_new') }}
              </button>
            </div>
          </Transition>
          <MediaSearchField
            v-model="query"
            :disabled="busy"
          />
          <MediaPickerGallery
            :items="items"
            :empty-message="search ? t('media.search_empty') : undefined"
            :selected="selected"
            :pagination="pagination"
            :loading="loading"
            :failed="failed"
            :busy="busy"
            @select="
              (item) => {
                clearUpload()
                selected = item
              }
            "
            @page="load"
          />
          <Transition name="collapse">
            <div
              v-if="selected"
              class="media-picker__selection"
            >
              <video
                v-if="selected.mime_type.startsWith('video/')"
                :src="selected.url"
                controls
                playsinline
              />
              <img
                v-else
                :src="selected.url"
                :alt="selected.display_name"
              />
              <div class="media-picker__actions">
                <span>{{ selected.display_name }}</span>
                <button
                  class="btn btn-primary"
                  :disabled="busy || !selected.can_reuse"
                  @click="useSelected"
                >
                  {{ t('media.use_unchanged') }}
                </button>
                <button
                  v-if="canWrite && rasterSelected"
                  class="btn btn-secondary"
                  :disabled="busy"
                  @click="startCrop(selected.url)"
                >
                  {{ t('media.crop_new') }}
                </button>
                <span
                  v-if="!selected.can_reuse"
                  class="media-picker__hint"
                  >{{ t('media.profile_crop_required') }}</span
                >
              </div>
            </div>
          </Transition>
          <p
            v-if="busy"
            role="status"
          >
            {{ t('common.saving') }}
          </p>
          <button
            class="btn btn-secondary"
            :disabled="busy"
            @click="changeOpen(false)"
          >
            {{ t('common.cancel') }}
          </button>
        </DialogContent>
      </Transition>
    </DialogPortal>
  </DialogRoot>
  <ImageCropperDialog
    :open="cropperOpen"
    @update:open="changeCropperOpen"
    :src="cropperSrc"
    :free-ratio="kind !== 'profile-image'"
    :saving="busy"
    :hide-overlay="open"
    @crop="(file) => upload(file, cropperName)"
  />
  <ErrorToast
    v-model:open="errorOpen"
    :msg="errorMessage"
  />
  <SuccessToast
    v-model:open="successOpen"
    :msg="t('media.staged')"
  />
</template>

<style scoped>
.media-picker__overlay--cropping {
  z-index: 202;
}

.media-picker {
  width: calc(100vw - 32px);
  max-width: 900px;
  max-height: calc(100dvh - 32px);
  overflow-y: auto;
  display: grid;
  gap: 16px;
}
.media-picker__upload--zone {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: center;
  gap: 12px;
  min-height: 96px;
  padding: 20px;
  color: var(--muted-foreground);
  background: color-mix(in oklch, var(--secondary) 55%, transparent);
  border: 2px dashed var(--control-border);
  border-radius: var(--radius-md);
  transition:
    border-color var(--transition),
    background-color var(--transition),
    color var(--transition);
}
.media-picker__upload--revealed {
  color: var(--primary-text, var(--primary));
  border-color: color-mix(in oklch, var(--primary) 70%, transparent);
  animation: media-picker-zone-pulse 1.4s ease-in-out infinite;
}
.media-picker__upload--over {
  color: var(--primary-text, var(--primary));
  background: color-mix(in oklch, var(--primary) 10%, transparent);
  border-color: var(--primary);
  border-style: solid;
}
.media-picker__upload--refused {
  color: var(--destructive);
  background: var(--destructive-subtle);
  border-color: var(--destructive);
}
.media-picker__zone-text {
  font-size: 14px;
  font-weight: 500;
}
@keyframes media-picker-zone-pulse {
  0%,
  100% {
    box-shadow: 0 0 0 0 color-mix(in oklch, var(--primary) 30%, transparent);
  }
  50% {
    box-shadow: 0 0 0 5px color-mix(in oklch, var(--primary) 14%, transparent);
  }
}
@media (prefers-reduced-motion: reduce) {
  .media-picker__upload--revealed {
    animation: none;
  }
}
.media-picker__header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
}
.media-picker__header > div {
  min-width: 0;
}
.media-picker__hint {
  color: var(--muted-foreground);
  font-size: 13px;
}
.media-picker__selection,
.media-picker__upload-preview {
  display: flex;
  gap: 12px;
  flex-wrap: wrap;
  align-items: center;
  padding: 12px;
  background: var(--secondary);
  border-radius: var(--radius-md);
}
.media-picker__selection img,
.media-picker__selection video,
.media-picker__upload-preview img,
.media-picker__upload-preview video {
  width: 160px;
  height: 120px;
  object-fit: contain;
}
.media-picker__actions {
  display: flex;
  flex: 1;
  gap: 8px;
  align-items: flex-start;
  flex-wrap: wrap;
  min-width: 0;
}
.media-picker__actions span {
  width: 100%;
  overflow-wrap: anywhere;
}
@media (max-width: 567px) {
  .media-picker__selection img,
  .media-picker__selection video {
    width: 100%;
  }
}
</style>
