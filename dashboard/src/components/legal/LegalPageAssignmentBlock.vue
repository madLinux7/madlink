<script setup lang="ts">
import { PhCheck, PhFileText, PhFolderOpen, PhPencil } from '@phosphor-icons/vue'
import { PhScales } from '@phosphor-icons/vue'
import { ref, computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { DialogRoot, DialogPortal, DialogOverlay, DialogContent, DialogTitle } from 'reka-ui'

import { useLegalStore } from '@/stores/legal'
import { usePageDraftStore } from '@/stores/pageDraft'
import { usePageStore } from '@/stores/page'
import LegalInfrastructureReviewNotice from './LegalInfrastructureReviewNotice.vue'
import LegalConfigEditor from './LegalConfigEditor.vue'
import DialogCloseButton from '@/components/ui/DialogCloseButton.vue'
import type { Legal, LegalType } from '@/types'
import OpenLinkButton from '@/components/nav/OpenLinkButton.vue'

const props = defineProps<{
  type: LegalType
  title: string
  modelValue: string | null
}>()

const emit = defineEmits<{
  (e: 'update:modelValue', value: string | null): void
  (e: 'assigned'): void
}>()

const { t } = useI18n()
const legalStore = useLegalStore()
const draftStore = usePageDraftStore()
const pageStore = usePageStore()

const dialogOpen = ref(false)
const editDialogOpen = ref(false)
const selectMode = ref(false)

const allLegals = computed(() => legalStore.legalsByType[props.type] ?? [])

const assignment = computed(() => {
  if (!props.modelValue) return null
  return allLegals.value.find((l) => l.id === props.modelValue) || null
})

const hasAssignment = computed(() => !!assignment.value)

const hasMissingImprintWarning = computed(
  () =>
    props.type === 'imprint' &&
    draftStore.page?.is_published &&
    pageStore.page?.legal_warnings?.some((warning) => warning.code === 'missing_imprint'),
)

const persistedAssignment = computed(() => legalStore.pageAssignment?.[props.type] ?? null)

const onepagerUrl = computed(() => {
  const page = pageStore.page
  if (!page) return ''

  const canonicalPath = persistedAssignment.value?.canonical_path
  if (!canonicalPath) return ''

  return `${page.public_url.replace(/\/$/, '')}/${canonicalPath}`
})

const showOnepagerLink = computed(() => {
  const persisted = persistedAssignment.value

  return Boolean(
    pageStore.page?.is_published && persisted?.is_active && persisted.id === props.modelValue,
  )
})

async function handleSaved(legal: Legal): Promise<void> {
  emit('update:modelValue', legal.id)
  dialogOpen.value = false
  selectMode.value = false
  emit('assigned')
}

function handleEditSaved(): void {
  editDialogOpen.value = false
}

function handleAssignExisting(legal: Legal) {
  emit('update:modelValue', legal.id)
  selectMode.value = false
}

function handleUnassign() {
  emit('update:modelValue', null)
  selectMode.value = false
}

function getDisplayName(l: Legal): string {
  if (l.name) return l.name
  if (l.company) return l.company
  if (l.external_url) return l.external_url
  return t('legal.untitled')
}
</script>

<template>
  <fieldset class="card card--border-heading assignment-block">
    <legend
      class="section-title section-title--reviewable card-border-heading card-heading-row"
      :class="{
        'section-title--infrastructure-review':
          hasMissingImprintWarning || assignment?.infrastructure_review?.required,
      }"
    >
      <h2 class="section-title assignment-block__title">
        <PhFileText
          class="section-title__icon"
          :size="20"
          aria-hidden="true"
        />
        {{ title }}
      </h2>
      <div class="assignment-block__actions heading-action">
        <LegalInfrastructureReviewNotice
          :key="`${pageStore.page?.id}-${assignment?.id}`"
          :legal="assignment"
        />
        <Transition name="collapse">
          <OpenLinkButton
            v-if="showOnepagerLink"
            :url="onepagerUrl"
          />
        </Transition>
      </div>
    </legend>

    <!-- Currently assigned -->
    <div
      v-if="hasAssignment"
      class="assigned-item"
    >
      <div class="assigned-item__left">
        <DialogRoot v-model:open="editDialogOpen">
          <button
            type="button"
            class="assigned-item__edit"
            :title="t('common.edit')"
            @click="editDialogOpen = true"
          >
            <PhPencil
              :size="20"
              color="var(--muted-foreground)"
            />
          </button>
          <DialogPortal>
            <DialogOverlay class="dialog-overlay" />
            <DialogContent class="dialog-content legal-dialog">
              <div class="legal-dialog__header">
                <DialogTitle class="legal-dialog__title">
                  {{ t('legal.edit_title', { title }) }}
                </DialogTitle>
                <DialogCloseButton />
              </div>
              <div class="legal-dialog__body">
                <LegalConfigEditor
                  dense-card
                  :legal="assignment"
                  :type="type"
                  @saved="handleEditSaved"
                  @cancel="editDialogOpen = false"
                />
              </div>
            </DialogContent>
          </DialogPortal>
        </DialogRoot>
        <div class="assigned-item__info">
          <span class="assigned-item__company">{{ getDisplayName(assignment!) }}</span>
          <span class="assigned-item__detail">{{
            assignment!.is_external ? t('legal.external_link') : t('legal.own_content')
          }}</span>
        </div>
      </div>
      <div class="assigned-item__actions">
        <button
          v-if="selectMode"
          class="btn btn-secondary btn-sm"
          style="padding: 6px 10px"
          @click="selectMode = false"
          :title="t('common.close')"
        >
          ✕
        </button>
        <button
          v-else
          class="btn btn-secondary btn-sm"
          @click="selectMode = true"
        >
          {{ t('legal.change') }}
        </button>
        <button
          class="btn btn-danger-ghost btn-sm"
          @click="handleUnassign"
        >
          {{ t('legal.unassign') }}
        </button>
      </div>
    </div>

    <!-- No assignment -->
    <div
      v-else
      class="empty-state"
    >
      <div class="empty-state__icon">
        <PhScales
          :size="24"
          :stroke-width="1.5"
          aria-hidden="true"
        />
      </div>
      <p class="empty-state__text">{{ t('legal.no_assignment') }}</p>
    </div>

    <!-- Select existing config list -->
    <Transition name="collapse">
      <div
        v-if="(selectMode || !hasAssignment) && allLegals.length > 0"
        class="select-list-section"
      >
        <div
          style="
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
          "
        >
          <div
            class="section-title"
            style="margin: 0; font-size: 11px"
          >
            <PhFolderOpen
              class="section-title__icon"
              :size="14"
              aria-hidden="true"
            />
            {{ t('legal.select_existing') }}
          </div>

          <button
            type="button"
            class="btn btn-ghost btn-sm"
            @click="dialogOpen = true"
          >
            + {{ t('legal.add_new') }}
          </button>
        </div>

        <div class="select-items">
          <button
            v-for="legal in allLegals"
            :key="legal.id"
            class="select-item"
            :class="{ 'select-item--active': legal.id === assignment?.id }"
            @click="handleAssignExisting(legal)"
          >
            <div class="select-item__info">
              <span class="select-item__name">{{ getDisplayName(legal) }}</span>
              <span class="select-item__detail">{{
                legal.is_external ? t('legal.external_link') : t('legal.own_content')
              }}</span>
            </div>
            <span
              v-if="legal.id === assignment?.id"
              class="select-item__check"
            >
              <PhCheck
                :size="18"
                :stroke-width="2.5"
                aria-hidden="true"
              />
            </span>
          </button>
        </div>
      </div>
    </Transition>

    <!-- Create new when there are no legals at all -->
    <div
      v-if="!hasAssignment && allLegals.length === 0"
      style="margin-top: 16px; display: flex; justify-content: center"
    >
      <button
        type="button"
        class="btn btn-primary btn-sm"
        @click="dialogOpen = true"
      >
        {{ t('legal.add_new') }}
      </button>
    </div>

    <DialogRoot v-model:open="dialogOpen">
      <DialogPortal>
        <DialogOverlay class="dialog-overlay" />
        <DialogContent class="dialog-content legal-dialog">
          <div class="legal-dialog__header">
            <DialogTitle class="legal-dialog__title">
              {{ t('legal.create_title', { title }) }}
            </DialogTitle>
            <DialogCloseButton />
          </div>
          <div class="legal-dialog__body">
            <LegalConfigEditor
              :type="type"
              :show-success-toast="false"
              @saved="handleSaved"
              @cancel="dialogOpen = false"
            />
          </div>
        </DialogContent>
      </DialogPortal>
    </DialogRoot>
  </fieldset>
</template>

<style scoped>
.assignment-block {
  margin-top: 0;
}

.assignment-block.card--border-heading > legend.card-heading-row {
  /* min-height: 48px; */
  margin-top: 0;
  padding: 2px 4px;
  /* border-width: 2px; */
  transform: none;
}

.assignment-block > legend:not(.section-title--infrastructure-review) {
  background: linear-gradient(var(--panel-border), var(--panel-border)) center / 100% 1px no-repeat;
}

.assignment-block > .section-title--infrastructure-review > * {
  background: inherit;
  color: inherit;
}

.assignment-block__title,
.assignment-block__actions {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
}

.assignment-block__actions {
  margin-left: auto;
  max-width: 100%;
}

.assignment-block__actions:empty {
  display: none;
}

.section-title__external-link {
  display: inline-flex;
  margin-left: auto;
  border-radius: var(--radius-sm);
  color: var(--primary);
}

.section-title__external-link:hover,
.section-title__external-link:focus-visible {
  color: var(--foreground);
}

.section-title__external-link:focus-visible {
  outline: 2px solid var(--primary);
  outline-offset: 3px;
}

.assigned-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 12px;
  border-radius: var(--radius-sm);
  border: 1px solid var(--border);
  flex-wrap: wrap;
  gap: 12px;
}

.assigned-item__left {
  display: flex;
  align-items: center;
  gap: 12px;
}

.assigned-item__edit {
  display: inline-flex;
  border-radius: 100%;
  padding: 8px;
  background: var(--secondary);
  color: var(--primary);
  cursor: pointer;
  transition: background var(--transition-smooth);
}

.assigned-item__edit:hover,
.assigned-item__edit:focus-visible {
  background: var(--surface-hover);
}

.assigned-item__info {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.assigned-item__company {
  font-size: 14px;
  font-weight: 600;
  color: var(--foreground);
}

.assigned-item__detail {
  font-size: 12px;
  color: var(--muted-foreground);
}

.assigned-item__actions {
  display: flex;
  align-items: center;
  gap: 8px;
}

.empty-state {
  background: var(--muted);
  border: 1px dashed var(--border);
  border-radius: var(--radius-sm);
  padding: 20px 16px;
  text-align: center;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
}

.empty-state__icon {
  color: var(--muted-foreground);
}

.empty-state__text {
  font-size: 13px;
  color: var(--muted-foreground);
  margin: 0;
}

.select-items {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.select-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 10px 12px;
  background: var(--muted);
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
  cursor: pointer;
  transition:
    background var(--transition),
    border-color var(--transition);
  text-align: left;
}

.select-item:hover {
  background: var(--card);
  border-color: var(--ring);
}

.select-item--active {
  border-color: var(--primary);
  background: color-mix(in oklch, var(--primary) 7%, transparent);
}

.select-item__info {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.select-item__name {
  font-size: 13px;
  font-weight: 600;
  color: var(--foreground);
}

.select-item__detail {
  font-size: 11px;
  color: var(--muted-foreground);
}

.select-item__check {
  color: var(--primary);
}

/* Dialog styles */
.legal-dialog {
  width: min(600px, 95vw);
  max-height: 85vh;
  display: flex;
  flex-direction: column;
}

.legal-dialog__header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding-bottom: 16px;
}

.legal-dialog__title {
  font-size: 18px;
  font-weight: 700;
}

.legal-dialog__body {
  overflow-y: auto;
  flex: 1;
}

.btn-sm {
  padding: 6px 12px;
  font-size: 13px;
}

.select-list-section {
  padding-top: 16px;
  margin-top: 16px;
  border-top: 1px solid var(--border);
  overflow: hidden;
}
</style>
