<script setup lang="ts">
import { PhHandshake, PhTrash } from '@phosphor-icons/vue'
import { computed, ref, shallowRef, useTemplateRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { Legal, LegalType } from '@/types'
import { useLegalStore } from '@/stores/legal'
import { useAuthStore } from '@/stores/auth'
import LegalInfrastructureReviewNotice from './LegalInfrastructureReviewNotice.vue'
import LegalConfigEditor from './LegalConfigEditor.vue'
import LegalInstanceAssignment from './LegalInstanceAssignment.vue'
import LegalResponsibilityDisclaimer from './LegalResponsibilityDisclaimer.vue'
import DisabledReasonTooltip from '@/components/ui/DisabledReasonTooltip.vue'
import { Separator } from 'reka-ui'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
import PageHeading from '@/components/ui/PageHeading.vue'
import SuccessToast from '@/components/ui/SuccessToast.vue'
import { Section as SectionIcon, ShieldKeyhole, TicketX } from '@lucide/vue'

const props = defineProps<{
  type: LegalType
}>()

const { t } = useI18n()
const legalStore = useLegalStore()
const auth = useAuthStore()

const legals = computed(() => legalStore.legalsByType[props.type] ?? [])

const activeLegalId = ref<string | null>(null)
const isCreating = ref(false)
const legalToDelete = shallowRef<Legal | null>(null)
const listTitle = useTemplateRef<HTMLElement>('listTitle')
const isDeleting = ref(false)
const showDeleteSuccess = ref(false)
const showDeleteError = ref(false)
let deleteTrigger: HTMLButtonElement | null = null

const deleteDescription = computed(() => {
  const legal = legalToDelete.value
  if (!legal) return ''

  return t('legal.delete_description', { name: getDisplayName(legal) })
})

const activeLegal = computed(() => {
  if (isCreating.value) return null
  if (!activeLegalId.value) return null
  return legals.value.find((l) => l.id === activeLegalId.value) ?? null
})

watch(
  () => legals.value,
  (newLegals) => {
    // If we have an active ID that no longer exists, clear it
    if (activeLegalId.value && !newLegals.find((l) => l.id === activeLegalId.value)) {
      activeLegalId.value = null
    }
  },
  { immediate: true },
)

function getDisplayName(l: Legal): string {
  if (l.name) return l.name
  if (l.company) return l.company
  if (l.external_url) return l.external_url
  return t('legal.untitled')
}

const typeLabelKey = {
  imprint: 'legal.imprint_title',
  privacy_policy: 'legal.privacy_title',
  terms_of_service: 'legal.terms_title',
  cancellation_policy: 'legal.cancellation_title',
} satisfies Record<LegalType, string>

const typeLabel = computed(() => t(typeLabelKey[props.type]))

const instanceType = computed(() =>
  props.type === 'imprint' || props.type === 'privacy_policy' ? props.type : null,
)
const showInstanceAssignment = computed(
  () => instanceType.value !== null && auth.user?.global_instance_wide_legals_capabilities.edit,
)

/** An instance text stays visibly undeletable for everyone who could delete it otherwise. */
function showsDelete(legal: Legal): boolean {
  return (
    legal.permissions.delete ||
    (legal.instance_wide && Boolean(auth.user?.global_legal_capabilities.delete))
  )
}

const headingDescription = computed(() => {
  switch (props.type) {
    case 'imprint':
      return t('page_heading.imprint_desc')
    case 'privacy_policy':
      return t('page_heading.privacy_desc')
    case 'terms_of_service':
      return t('page_heading.terms_desc')
    case 'cancellation_policy':
      return t('page_heading.cancellation_desc')
    default:
      return ''
  }
})

const headingIcon = computed(() => {
  switch (props.type) {
    case 'imprint':
      return SectionIcon
    case 'privacy_policy':
      return ShieldKeyhole
    case 'terms_of_service':
      return PhHandshake
    case 'cancellation_policy':
      return TicketX
    default:
      return SectionIcon
  }
})

function startCreating() {
  isCreating.value = true
  activeLegalId.value = null
}

function selectLegal(l: Legal) {
  isCreating.value = false
  activeLegalId.value = l.id
}

function handleSaved(savedLegal: Legal) {
  isCreating.value = false
  activeLegalId.value = savedLegal.id
}

function handleCancel() {
  isCreating.value = false
  activeLegalId.value = null
}

function requestDelete(legal: Legal, event: MouseEvent) {
  deleteTrigger = event.currentTarget as HTMLButtonElement
  legalToDelete.value = legal
}

function closeDeleteDialog() {
  if (!isDeleting.value) legalToDelete.value = null
}

function restoreDeleteFocus(event: Event) {
  event.preventDefault()
  const target = deleteTrigger?.isConnected ? deleteTrigger : listTitle.value
  target?.focus()
  deleteTrigger = null
}

async function deleteLegal() {
  const legal = legalToDelete.value
  if (!legal || isDeleting.value) return

  isDeleting.value = true
  showDeleteError.value = false
  showDeleteSuccess.value = false
  try {
    await legalStore.remove(legal.id, legal.assigned_pages?.map((page) => page.id) ?? [])
    legalToDelete.value = null
    showDeleteSuccess.value = true
  } catch {
    showDeleteError.value = true
  } finally {
    isDeleting.value = false
  }
}
</script>

<template>
  <div class="legal-route-stack">
    <PageHeading
      :icon="headingIcon"
      :eyebrow="t('page_heading.legal_documents')"
      :title="typeLabel"
      :description="headingDescription"
    />

    <div class="legal-section">
      <!-- List Pane -->
      <div class="legal-list-pane">
        <div class="legal-list-header">
          <div
            ref="listTitle"
            class="section-title section-title--reviewable"
            tabindex="-1"
            :class="{
              'section-title--infrastructure-review': legals.some(
                (legal) => legal.infrastructure_review?.required,
              ),
            }"
          >
            {{ typeLabel }}
          </div>
          <button
            v-if="auth.user?.global_legal_capabilities.create"
            class="btn btn-sm btn-primary"
            @click="startCreating"
          >
            + {{ t('legal.add_new') }}
          </button>
        </div>

        <div class="legal-list">
          <div
            v-if="legals.length === 0"
            class="legal-list-empty"
          >
            {{ t('legal.no_configs') }}
          </div>

          <div
            v-for="l in legals"
            :key="l.id"
            class="legal-list-item"
            :class="{ 'legal-list-item--active': !isCreating && activeLegal?.id === l.id }"
            @click="selectLegal(l)"
          >
            <div class="legal-list-item__content">
              <button
                type="button"
                class="legal-list-item__title"
                @click.stop="selectLegal(l)"
              >
                {{ getDisplayName(l) }}
              </button>
              <div class="legal-list-item__meta">
                {{ l.is_external ? t('legal.external_link') : t('legal.own_content') }}
                <span
                  v-if="l.is_active"
                  class="legal-badge-active"
                  >{{ t('common.active') }}</span
                >
              </div>
            </div>
            <div
              class="legal-list-item__notice"
              @click.stop
            >
              <LegalInfrastructureReviewNotice :legal="l" />
            </div>
            <span
              v-if="showsDelete(l)"
              class="legal-list-item__delete-slot"
              @click.stop
            >
              <DisabledReasonTooltip
                :reason="l.instance_wide ? t('legal.instance_wide_delete_blocked') : null"
              >
                <button
                  type="button"
                  class="btn btn-danger-ghost legal-list-item__delete"
                  :title="l.instance_wide ? undefined : t('common.delete')"
                  :aria-label="t('legal.delete_label', { name: getDisplayName(l) })"
                  :disabled="l.instance_wide"
                  @click.stop="requestDelete(l, $event)"
                >
                  <PhTrash
                    :size="18"
                    aria-hidden="true"
                  />
                </button>
              </DisabledReasonTooltip>
            </span>
          </div>
        </div>
      </div>

      <!-- Editor Pane -->
      <div class="legal-editor-pane">
        <div
          v-if="activeLegal && !activeLegal.permissions.update"
          class="legal-read-only"
        >
          {{ t('legal.read_only') }}
        </div>
        <fieldset
          v-if="isCreating || activeLegal"
          :disabled="Boolean(activeLegal && !activeLegal.permissions.update)"
          class="legal-editor-fieldset"
        >
          <LegalConfigEditor
            :key="isCreating ? 'new' : activeLegal?.id"
            :legal="activeLegal"
            :type="type"
            :show-notice="false"
            @saved="handleSaved"
            @cancel="handleCancel"
          />
        </fieldset>
        <div
          v-else
          class="legal-editor-empty"
        >
          <div class="legal-editor-empty__icon">📄</div>
          <p>{{ t('legal.select_or_create') }}</p>
        </div>
      </div>
    </div>
    <template v-if="showInstanceAssignment && instanceType">
      <Separator class="legal-instance-separator" />
      <LegalInstanceAssignment :type="instanceType" />
    </template>
    <LegalResponsibilityDisclaimer />
    <ConfirmDialog
      :open="legalToDelete !== null"
      :title="t('legal.delete_confirm')"
      :description="deleteDescription"
      :confirm-text="t('common.delete')"
      :loading="isDeleting"
      danger
      @cancel="closeDeleteDialog"
      @confirm="deleteLegal"
      @close-auto-focus="restoreDeleteFocus"
    >
      <template #details>
        <div
          v-if="legalToDelete?.assigned_pages?.length"
          class="legal-delete-pages"
        >
          <p>{{ t('legal.delete_affected_pages') }}</p>
          <ol class="numbered-list">
            <li
              v-for="page in legalToDelete.assigned_pages"
              :key="page.id"
            >
              /{{ page.slug }}
            </li>
          </ol>
        </div>
      </template>
    </ConfirmDialog>
    <SuccessToast
      v-model:open="showDeleteSuccess"
      :msg="t('legal.deleted')"
    />
    <ErrorToast
      v-model:open="showDeleteError"
      :msg="t('legal.delete_failed')"
    />
  </div>
</template>

<style scoped>
.legal-route-stack {
  display: grid;
  gap: 16px;
}

.legal-instance-separator {
  height: 1px;
  background: var(--border);
}

.legal-section {
  display: grid;
  grid-template-columns: 1fr;
  gap: 24px;
}

@media (min-width: 900px) {
  .legal-section {
    grid-template-columns: 420px 1fr;
  }
}

.legal-list-pane {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.legal-list-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
}

.legal-list-title {
  font-size: 16px;
  font-weight: 700;
  margin: 0;
}

.legal-list {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.legal-list-empty {
  font-size: 13px;
  color: var(--muted-foreground);
  padding: 16px;
  text-align: center;
  background: var(--muted);
  border-radius: var(--radius-sm);
  border: 1px dashed var(--border);
}

.legal-list-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 8px;
  padding: 12px;
  background: var(--muted);
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
  cursor: pointer;
  transition:
    background var(--transition),
    border-color var(--transition),
    box-shadow var(--transition);
}

.legal-list-item:hover {
  border-color: var(--muted-foreground);
}

.legal-list-item--active {
  background: var(--card);
  border-color: var(--primary);
  box-shadow: 0 0 0 1px var(--primary);
}

.legal-list-item__content {
  display: flex;
  flex-direction: column;
  gap: 2px;
  overflow: hidden;
  flex: 1 1 120px;
}

.legal-list-item__notice {
  min-width: 0;
}

.legal-list-item__delete-slot {
  display: inline-flex;
}

.legal-list-item__notice:empty {
  display: none;
}

.legal-list-item__title {
  background: none;
  border: none;
  text-align: left;
  cursor: pointer;
  font-size: 14px;
  font-weight: 600;
  color: var(--foreground);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.legal-list-item__title:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 2px;
}

.legal-list-item__meta {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 11px;
  color: var(--muted-foreground);
}

.legal-badge-active {
  background: var(--success-subtle);
  color: var(--success);
  padding: 2px 6px;
  border-radius: 12px;
  font-weight: 600;
}

.legal-list-item__delete {
  flex: 0 0 36px;
  width: 36px;
  padding: 0;
}

.legal-delete-pages {
  margin-top: 12px;
  color: var(--muted-foreground);
  font-size: 14px;
  line-height: 1.5;
  overflow-wrap: anywhere;
}

.legal-delete-pages ol {
  margin-top: 4px;
}

.legal-editor-pane {
  display: flex;
  flex-direction: column;
}

.legal-editor-fieldset {
  min-width: 0;
  margin: 0;
  padding: 0;
  border: 0;
}

.legal-editor-empty {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  height: 100%;
  min-height: 300px;
  background: var(--muted);
  border: 1px dashed var(--border);
  border-radius: var(--radius-md);
  color: var(--muted-foreground);
  text-align: center;
  gap: 12px;
}

.legal-editor-empty__icon {
  font-size: 32px;
  opacity: 0.5;
}
</style>
