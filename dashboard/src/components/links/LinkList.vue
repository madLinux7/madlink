<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import MadlinkSwitch from '@/components/ui/MadlinkSwitch.vue'
import { PhArrowRight, PhCheck } from '@phosphor-icons/vue'
import { PhLink } from '@phosphor-icons/vue'
import { computed, nextTick, ref, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import draggable from 'vuedraggable'
import { CheckboxIndicator, CheckboxRoot } from 'reka-ui'
import LinkItem from './LinkItem.vue'
import ImportDialog from './ImportDialog.vue'
import MadlinkSelectField from '@/components/ui/MadlinkSelectField.vue'

import type { DraftLink } from '@/types'
import PageHeading from '@/components/ui/PageHeading.vue'
import { usePageDraftStore } from '@/stores/pageDraft'
import { useAuthStore } from '@/stores/auth'
import type { PreviewLinkActivation } from '@/composables/usePreviewLinkNavigation'

defineProps<{ activation?: PreviewLinkActivation | null }>()
const emit = defineEmits<{ activated: [sequence: number] }>()

const { t } = useI18n()
const draft = usePageDraftStore()
const auth = useAuthStore()
const utmSwitchId = useId()
const importOpen = ref(false)
const expandedLinkKey = ref<string | null>(null)
const wizardLinkKeys = ref<Set<string>>(new Set())
const selectedLinkIds = ref<Set<string>>(new Set())
const selectedBulkAction = ref('')
const draftLinks = computed({
  get: () => draft.links,
  set: (value: DraftLink[]) => draft.setLinks(value),
})
const forwardUTMs = computed({
  get: () => draft.page?.forward_utms ?? false,
  set: (value: boolean) => draft.patchPage({ forward_utms: value }, 'none'),
})
const keyOf = (link: DraftLink): string => link.id ?? link.client_key ?? ''
const selectedIds = computed(() => [...selectedLinkIds.value])
const selectedActiveIds = computed(() =>
  selectedIds.value.filter((id) => !draft.pendingDeleteKeys.includes(id)),
)
const selectedPendingDeleteIds = computed(() =>
  selectedIds.value.filter((id) => draft.pendingDeleteKeys.includes(id)),
)
const allSelected = computed(
  () =>
    draftLinks.value.length > 0 &&
    draftLinks.value.every((link) => selectedLinkIds.value.has(keyOf(link))),
)
const bulkActionOptions = computed(() => [
  { value: 'enable', label: t('links.enable'), disabled: selectedActiveIds.value.length === 0 },
  { value: 'disable', label: t('links.disable'), disabled: selectedActiveIds.value.length === 0 },
  { value: 'delete', label: t('links.delete'), disabled: selectedActiveIds.value.length === 0 },
  {
    value: 'restore',
    label: t('links.restore'),
    disabled: selectedPendingDeleteIds.value.length === 0,
  },
])

function toggleSelection(id: string, selected: boolean): void {
  const next = new Set(selectedLinkIds.value)
  if (selected) {
    next.add(id)
  } else {
    next.delete(id)
  }
  selectedLinkIds.value = next
}
function toggleSelectAll(value: boolean | 'indeterminate'): void {
  selectedLinkIds.value = value === true ? new Set(draftLinks.value.map(keyOf)) : new Set()
}
function updateVisible(link: DraftLink, visible: boolean): void {
  if (draft.pendingDeleteKeys.includes(keyOf(link))) return
  draft.setLinks(
    draftLinks.value.map((item) =>
      keyOf(item) === keyOf(link) ? { ...item, is_visible: visible } : item,
    ),
  )
}
function applyBulkAction(action: string): void {
  selectedBulkAction.value = ''
  if (action === 'delete') draft.stageLinkDeletion(selectedActiveIds.value)
  if (action === 'restore') draft.restoreLinkDeletion(selectedPendingDeleteIds.value)
  if (action === 'enable' || action === 'disable') {
    draft.setLinks(
      draftLinks.value.map((link) =>
        selectedActiveIds.value.includes(keyOf(link))
          ? { ...link, is_visible: action === 'enable' }
          : link,
      ),
    )
  }
  selectedLinkIds.value = new Set()
}
async function openCreate(): Promise<void> {
  const link = draft.addLink()
  expandedLinkKey.value = keyOf(link)
  if (link.client_key) wizardLinkKeys.value = new Set(wizardLinkKeys.value).add(link.client_key)
  await nextTick()
  const editor = document.getElementById(`link-item-${keyOf(link)}`)
  const input = editor?.querySelector<HTMLInputElement>('[data-create-link-url]')
  input?.focus({ preventScroll: true })
  input?.scrollIntoView({
    behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
    block: 'center',
  })
}
function onDragEnd(): void {
  draft.setLinks(draftLinks.value.map((link, index) => ({ ...link, sort_order: index })))
}
function onImported(): void {
  importOpen.value = false
}
function completeWizard(key: string): void {
  const next = new Set(wizardLinkKeys.value)
  next.delete(key)
  wizardLinkKeys.value = next
}
</script>

<template>
  <PageHeading
    :icon="PhLink"
    :title="t('nav.links')"
    :description="t('page_heading.links_desc')"
  />

  <BorderHeadingCard
    :icon="PhLink"
    :title="t('links.collection')"
    :description="t('links.list_desc')"
    class="link-list"
  >
    <div
      v-if="draftLinks.length === 0"
      class="list-empty"
    >
      {{ t('links.no_links') }}
    </div>

    <div class="link-list__header">
      <div
        v-if="draftLinks.length > 0"
        class="link-list__bulk-actions"
      >
        <div style="display: flex; align-items: center">
          <CheckboxRoot
            class="link-list__select-all"
            :model-value="allSelected"
            :aria-label="t('links.select_all')"
            @update:model-value="toggleSelectAll"
          >
            <CheckboxIndicator class="link-list__select-all-indicator"
              ><PhCheck :size="14"
            /></CheckboxIndicator>
          </CheckboxRoot>
          <span class="link-list__selection-count">
            {{ t('links.selected', { count: selectedIds.length }) }}
          </span>
        </div>

        <MadlinkSelectField
          id="link-bulk-action"
          :model-value="selectedBulkAction"
          class="link-list__action-select"
          :placeholder="t('links.bulk_action')"
          :options="bulkActionOptions"
          :disabled="selectedIds.length === 0"
          :aria-label="t('links.bulk_action')"
          @update:model-value="applyBulkAction"
        />
      </div>
      <button
        id="add-link-btn"
        type="button"
        class="btn btn-primary link-list__add-button"
        @click="openCreate"
      >
        + {{ t('links.add') }}
      </button>
    </div>

    <draggable
      v-if="draftLinks.length > 0"
      :list="draftLinks"
      :animation="200"
      :item-key="keyOf"
      handle=".drag-handle"
      class="link-list__wrapper"
      ghost-class="drag-ghost"
      @end="onDragEnd"
    >
      <template #item="{ element }">
        <LinkItem
          :id="`link-item-${keyOf(element)}`"
          :link="element"
          :expanded="expandedLinkKey === keyOf(element)"
          @update:expanded="expandedLinkKey = $event ? keyOf(element) : null"
          :activation="activation?.key === keyOf(element) ? activation.sequence : undefined"
          @activated="emit('activated', $event)"
          :selected="selectedLinkIds.has(keyOf(element))"
          :pending-deletion="draft.pendingDeleteKeys.includes(keyOf(element))"
          :wizard-enabled="wizardLinkKeys.has(keyOf(element))"
          @toggle-visible="updateVisible(element, $event)"
          @toggle-selected="toggleSelection(keyOf(element), $event)"
          @wizard-complete="completeWizard(keyOf(element))"
        />
      </template>
    </draggable>
  </BorderHeadingCard>

  <BorderHeadingCard
    :icon="PhArrowRight"
    :title="t('links.utm_forwarding')"
    :description="t('links.utm_forwarding_desc')"
    :label-for="utmSwitchId"
    group-action
  >
    <template #action>
      <MadlinkSwitch
        v-model="forwardUTMs"
        :id="utmSwitchId"
      />
    </template>
  </BorderHeadingCard>

  <template v-if="auth.user?.link_import_available">
    <div class="import-section">
      <span>{{ t('import.intro_text') }}</span>
      <button
        class="btn btn-secondary btn-small"
        @click="importOpen = true"
      >
        {{ t('import.btn_import_now') }}
      </button>
    </div>

    <ImportDialog
      v-model:open="importOpen"
      @imported="onImported"
    />
  </template>
</template>

<style scoped>
.link-list {
  display: flex;
  flex-direction: column;
}

.list-empty {
  margin-bottom: 16px;
}

.link-list__add {
  display: flex;
  justify-content: flex-end;
  margin-top: 16px;
}

.link-list__bulk-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  flex: 1 1 240px;
  min-width: 0;
  padding-inline-start: 13px;
}

.link-list__selection-count {
  color: var(--muted-foreground);
  font-size: 13px;
  font-weight: 600;
}

.link-list__select-all {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 20px;
  height: 20px;
  flex-shrink: 0;
  margin-right: 8px;
  border: 1px solid var(--input);
  border-radius: 5px;
  color: var(--primary-foreground);
  cursor: pointer;
  transition:
    border-color var(--transition),
    background var(--transition),
    box-shadow var(--transition);
}

.link-list__select-all[data-state='checked'] {
  border-color: var(--primary);
  background: var(--primary);
}

.link-list__select-all:focus-visible {
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--primary) 28%, transparent);
}

@media (pointer: coarse) {
  .link-list__select-all {
    position: relative;
  }

  .link-list__select-all::after {
    content: '';
    position: absolute;
    inset: -12px;
  }
}

.link-list__select-all-indicator {
  font-size: 13px;
  font-weight: 800;
  line-height: 1;
}

.link-list__action-select {
  width: 156px;
  max-width: 100%;
}

.link-list__action-select :deep(.madlink-select-field__trigger) {
  min-height: 32px;
  padding-block: 5px;
  font-size: 13px;
}

.link-list__add .btn {
  width: 100%;
  justify-content: center;
}

.link-create-editor {
  overflow: hidden;
  margin-top: 8px;
  border: 2px dashed var(--border);
  border-radius: var(--radius-sm);
}

.link-list__wrapper {
  display: grid;
  row-gap: 8px;
}

.link-list__header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
  margin-bottom: 16px;
}

.link-list__add-button {
  flex-shrink: 0;
  margin-inline-start: auto;
}

:global(.drag-ghost) {
  opacity: 0.4;
}

.import-section {
  padding: 16px;
  background-color: var(--muted);
  border: 1px solid var(--border);
  border-radius: 8px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
}
.import-section span {
  font-size: 14px;
  color: var(--muted-foreground);
}
.btn-small {
  padding: 6px 12px;
  font-size: 14px;
}

@media (max-width: 640px) {
  .link-list__bulk-actions {
    gap: 6px;
    padding-inline: 10px;
  }

  .link-list__selection-count {
    margin-right: auto;
  }
}
</style>
