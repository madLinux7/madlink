<script setup lang="ts">
import { PhArrowRight } from '@phosphor-icons/vue'
import { computed, onMounted, ref, watch } from 'vue'

import { useI18n } from 'vue-i18n'
import { getAccounts, type AccountRecord } from '@/api/accounts'
import { getAllPages } from '@/api/page'
import { previewTransfer, transferPage, type TransferPreview } from '@/api/ownership'
import type { Page } from '@/types'
import { bytesToHumanReadable } from '@/utils/bytesToHumanReadable'
import { usePageStore } from '@/stores/page'
import AccountPicker from './AccountPicker.vue'
import MadlinkSelectField from '@/components/ui/MadlinkSelectField.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import DisabledReasonTooltip from '@/components/ui/DisabledReasonTooltip.vue'
import SuccessToast from '@/components/ui/SuccessToast.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
import { useActionFeedback } from '@/composables/useActionFeedback'
const { t, locale } = useI18n()
const accounts = ref<AccountRecord[]>([])
const pages = ref<Page[]>([])
const pageId = ref('')
const ownerId = ref('')
const preview = ref<TransferPreview | null>(null)
const confirmOpen = ref(false)
const loading = ref(true)
const feedback = useActionFeedback()
const { busy, successMessage, errorMessage, successToastOpen, errorToastOpen } = feedback
const selectedPage = computed(() => pages.value.find((page) => page.id === pageId.value))
const owners = computed(() =>
  accounts.value.filter(
    (account) => account.role !== 'employee' && account.id !== selectedPage.value?.owner_user_id,
  ),
)
const noOtherOwner = computed(() => !loading.value && owners.value.length === 0)
watch(
  pageId,
  () => {
    ownerId.value = ''
    preview.value = null
    confirmOpen.value = false
  },
  { flush: 'sync' },
)
watch(owners, (available) => {
  if (ownerId.value && !available.some((account) => account.id === ownerId.value))
    ownerId.value = ''
})
const pageOptions = computed(() =>
  pages.value.map((page) => ({
    value: page.id,
    label: page.title || page.slug,
    description: `/${page.slug}`,
  })),
)
const quotaKeys = ['pages', 'links', 'storage_bytes']
watch([pageId, ownerId], () => {
  preview.value = null
  confirmOpen.value = false
  if (pageId.value && owners.value.some((account) => account.id === ownerId.value)) {
    void inspect()
  }
})
function amount(key: string, value: number | null): string {
  if (value === null) return t('ownership.unlimited')
  if (key !== 'storage_bytes') return value.toLocaleString(locale.value)
  return bytesToHumanReadable(value, locale.value)
}
async function load() {
  ;[accounts.value, pages.value] = await Promise.all([getAccounts(), getAllPages()])
}
async function inspect() {
  await feedback.run(async () => {
    preview.value = await previewTransfer(pageId.value, ownerId.value)
  }, '')
}
async function transfer() {
  if (!preview.value) return
  const current = preview.value
  confirmOpen.value = false
  await feedback.run(async () => {
    await transferPage(current.page.id, current.target.id, current.confirmation)
    preview.value = null
    await load()
    await usePageStore().fetchAll()
  }, t('ownership.transferred'))
  // Selecting a target again requests a fresh preview after a rejected confirmation.
  preview.value = null
  ownerId.value = ''
}
onMounted(async () => {
  await feedback.run(load, '')
  loading.value = false
})
</script>
<template>
  <section
    class="card v-stack assignment-form"
    :aria-busy="loading || busy"
  >
    <div class="assignment-selection">
      <div class="form-field">
        <label for="assignment-page">{{ t('ownership.page') }}</label>
        <MadlinkSelectField
          id="assignment-page"
          v-model="pageId"
          :options="pageOptions"
          :placeholder="t('ownership.choose_page')"
          :disabled="loading || busy"
        />
      </div>
      <PhArrowRight
        class="assignment-arrow"
        :size="24"
        aria-hidden="true"
      />
      <div class="form-field">
        <label for="assignment-owner">{{ t('ownership.target') }}</label>
        <DisabledReasonTooltip
          :reason="noOtherOwner ? t('ownership.no_other_owner') : null"
        >
          <AccountPicker
            id="assignment-owner"
            v-model="ownerId"
            :accounts="owners"
            :placeholder="t('ownership.choose_owner')"
            :disabled="loading || busy || !selectedPage || noOtherOwner"
          />
        </DisabledReasonTooltip>
      </div>
    </div>
    <Transition name="collapse">
      <div
        v-if="preview"
        class="v-stack transfer-preview"
      >
        <h3>{{ preview.source.name }} → {{ preview.target.name }}</h3>
        <p>{{ t('ownership.revocation', { count: preview.grants.length }) }}</p>
        <ol
          v-if="preview.grants.length"
          class="numbered-list"
        >
          <li
            v-for="grant in preview.grants"
            :key="grant.id"
          >
            <strong>{{ grant.user?.name || grant.user_id }}</strong>
            <ol class="numbered-list">
              <template
                v-for="scope in [
                  'profile',
                  'design',
                  'links',
                  'support',
                  'analytics',
                  'media',
                ] as const"
                :key="scope"
              >
                <li v-if="grant[scope] !== 'none'">
                  {{ t(`ownership.scopes.${scope}`) }}: {{ t(`ownership.access.${grant[scope]}`) }}
                </li>
              </template>
              <li v-if="grant.can_change_slug">{{ t('ownership.slug_permission') }}</li>
            </ol>
          </li>
        </ol>
        <p>{{ t('ownership.drafts', { count: preview.drafts.length }) }}</p>
        <div class="quota-table">
          <table>
            <caption>
              {{
                t('ownership.target_quotas')
              }}
            </caption>
            <thead>
              <tr>
                <th>{{ t('ownership.quota') }}</th>
                <th>{{ t('ownership.current') }}</th>
                <th>{{ t('ownership.increase') }}</th>
                <th>{{ t('ownership.limit') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="key in quotaKeys"
                :key="key"
                :class="{ exceeded: preview.exceeded.includes(key) }"
              >
                <th>{{ t(`ownership.${key}`) }}</th>
                <td>{{ amount(key, preview.quotas[key]!.usage) }}</td>
                <td>+{{ amount(key, preview.growth[key] ?? 0) }}</td>
                <td>{{ amount(key, preview.quotas[key]!.limit) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <h4>{{ t('ownership.media') }}</h4>
        <p v-if="!preview.media.length">{{ t('ownership.no_media') }}</p>
        <ol
          v-else
          class="numbered-list"
        >
          <li
            v-for="file in preview.media"
            :key="file.id"
          >
            <strong>{{ file.name }}</strong> · {{ amount('storage_bytes', file.bytes) }}
            <ol
              v-if="file.blocking_pages.length"
              class="numbered-list"
            >
              <li
                v-for="page in file.blocking_pages"
                :key="page.id"
              >
                {{ t('ownership.used_on') }}: {{ page.title }} (/{{ page.slug }})
              </li>
            </ol>
            <p v-if="file.blocking_drafts.length">
              {{ t('ownership.other_drafts', { count: file.blocking_drafts.length }) }}
            </p>
            <p v-if="file.unavailable">{{ t('ownership.unavailable') }}</p>
          </li>
        </ol>
        <p
          v-if="!preview.allowed"
          class="exceeded"
        >
          {{ t('ownership.blocked') }}
        </p>
        <button
          class="btn btn-primary"
          :disabled="busy || !preview.allowed || preview.source.id === preview.target.id"
          @click="confirmOpen = true"
        >
          {{ t('ownership.transfer') }}
        </button>
      </div>
    </Transition>
  </section>
  <ConfirmDialog
    :open="confirmOpen"
    :title="t('ownership.transfer')"
    :description="t('ownership.confirm_transfer')"
    :loading="busy"
    @update:open="confirmOpen = $event"
    @confirm="transfer"
  />
  <SuccessToast
    v-model:open="successToastOpen"
    :msg="successMessage"
  />
  <ErrorToast
    v-model:open="errorToastOpen"
    :msg="errorMessage"
  />
</template>
<style scoped>
.assignment-form {
  padding: 16px;
}
.assignment-selection {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 24px minmax(0, 1fr);
  align-items: end;
  gap: 20px;
}
.assignment-selection .form-field {
  min-width: 0;
}
.assignment-selection :deep(.madlink-select-field__trigger) {
  min-height: 48px;
}
.assignment-selection :deep(.disabled-reason) {
  display: flex;
}
.assignment-selection :deep(.disabled-reason > *) {
  flex: 1;
  min-width: 0;
}
.assignment-arrow {
  align-self: end;
  margin-bottom: 12px;
  color: var(--muted-foreground);
}
@media (max-width: 640px) {
  .assignment-selection {
    grid-template-columns: minmax(0, 1fr);
    gap: 12px;
  }
  .assignment-arrow {
    justify-self: center;
    margin-bottom: 0;
    transform: rotate(90deg);
  }
}
.assignment-form .btn {
  width: max-content;
  max-width: 100%;
}
.transfer-preview {
  gap: 16px;
  min-width: 0;
}
.quota-table {
  overflow-x: auto;
}
table {
  border-collapse: collapse;
  width: 100%;
  text-align: left;
  font-size: 13px;
}
caption {
  text-align: left;
  font-weight: 600;
  margin-bottom: 12px;
}
th,
td {
  padding: 10px 12px;
  border-bottom: 1px solid var(--border);
  white-space: nowrap;
}
.exceeded {
  color: var(--destructive, #dc2626);
}
</style>
