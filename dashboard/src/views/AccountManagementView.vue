<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import MadlinkSwitch from '@/components/ui/MadlinkSwitch.vue'
import { PhCheck, PhCaretDown, PhPlus, PhUsers } from '@phosphor-icons/vue'
import InvitationManagement from '@/components/invitations/InvitationManagement.vue'

import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { isAxiosError } from 'axios'
import {
  TabsRoot,
  TabsList,
  TabsTrigger,
  TabsContent,
  CheckboxIndicator,
  CheckboxRoot,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuPortal,
  DropdownMenuRoot,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
  type CheckboxCheckedState,
} from 'reka-ui'
import * as accountsApi from '@/api/accounts'
import * as pageApi from '@/api/page'
import { getFeatures } from '@/api/globalSettings'
import type { AccountPermissionsPayload, AccountRecord } from '@/api/accounts'
import AccountMembershipCard from '@/components/accounts/AccountMembershipCard.vue'
import AccountDeletionCard from '@/components/accounts/AccountDeletionCard.vue'
import AccountLimits from '@/components/accounts/AccountLimits.vue'
import { quotaErrorMessage } from '@/api/quotaError'
import AccountRoleFields from '@/components/accounts/AccountRoleFields.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import DisabledReasonTooltip from '@/components/ui/DisabledReasonTooltip.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
import PermissionsTable from '@/components/ui/PermissionsTable.vue'
import AccountPicker from '@/components/accounts/AccountPicker.vue'
import PageGrantEditor from '@/components/accounts/PageGrantEditor.vue'
import SuccessToast from '@/components/ui/SuccessToast.vue'
import type { Page } from '@/types'
import PageHeading from '@/components/ui/PageHeading.vue'

type LegalCapability = 'create' | 'edit' | 'delete'
type SecurityAction = 'reset-totp' | 'clear-passkeys'

const accounts = ref<AccountRecord[]>([])
const { t } = useI18n()
const pages = ref<Page[]>([])
const selectedId = ref<string | null>(null)
const loading = ref(true)
const busy = ref(false)
const createOpen = ref(false)
const creationMode = ref('manual')
const emailInvitesEnabled = ref(false)
const successMessage = ref('')
const errorMessage = ref('')
const successToastOpen = ref(false)
const errorToastOpen = ref(false)
const replacementPassword = ref('')
const replacementPasswordConfirmation = ref('')
const pendingSecurityAction = ref<SecurityAction | null>(null)

function emptyCreateForm() {
  return {
    role: 'owner' as 'owner' | 'employee',
    account_owner_id: '',
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    legal_create: false,
    legal_edit: false,
    legal_delete: false,
  }
}

const createForm = ref(emptyCreateForm())
const permissionsDraft = ref<Omit<AccountPermissionsPayload, 'account_version'>>({
  legal: { create: false, edit: false, delete: false },
  infrastructure: { edit: false },
  instance_wide_legals: { edit: false },
  themes: { install: false, uninstall: false },
  page_access: [],
})
const accountIsActive = ref(false)

const createCapabilityFields: Record<
  LegalCapability,
  'legal_create' | 'legal_edit' | 'legal_delete'
> = {
  create: 'legal_create',
  edit: 'legal_edit',
  delete: 'legal_delete',
}

const legalPermissionColumns = computed(() => [
  { key: 'edit', label: t('accounts.edit_permission') },
  { key: 'create', label: t('accounts.create_permission') },
  { key: 'delete', label: t('accounts.delete_permission') },
])
const legalPermissionRows = computed(() => [
  { key: 'legal', label: t('accounts.legal_permissions') },
])
const globalPermissionRows = computed(() => [
  ...legalPermissionRows.value,
  { key: 'infrastructure', label: t('infrastructure.permission_label') },
  {
    key: 'instance_wide_legals',
    label: t('accounts.instance_wide_legals_permissions'),
    disabled: !permissionsDraft.value.legal.edit,
    disabledReason: permissionsDraft.value.legal.edit
      ? null
      : t('accounts.instance_wide_legals_requires_legal_edit'),
  },
  ...(selected.value?.role === 'owner'
    ? [{ key: 'themes', label: t('accounts.theme_permissions') }]
    : []),
])
const selected = computed(
  () => accounts.value.find((account) => account.id === selectedId.value) ?? null,
)
const grantablePages = computed(() =>
  selected.value?.role === 'employee'
    ? pages.value.filter((page) => page.owner_user_id === selected.value?.account_owner_id)
    : [],
)
const selectedOwner = computed(() =>
  accounts.value.find((account) => account.id === selected.value?.account_owner_id),
)
const securityConfirmationTitle = computed(() =>
  pendingSecurityAction.value === 'reset-totp'
    ? t('accounts.reset_authenticator_confirmation_title')
    : t('accounts.clear_passkeys_confirmation_title'),
)
const securityConfirmationDescription = computed(() =>
  pendingSecurityAction.value === 'reset-totp'
    ? t('accounts.reset_authenticator_confirmation_description')
    : t('accounts.clear_passkeys_confirmation_description'),
)
const securityConfirmationButton = computed(() =>
  pendingSecurityAction.value === 'reset-totp'
    ? t('accounts.reset_authenticator')
    : t('accounts.clear_passkeys'),
)

function isLegalCapability(key: string): key is LegalCapability {
  return key === 'create' || key === 'edit' || key === 'delete'
}

function createPermissionIsChecked(key: string): boolean {
  return isLegalCapability(key) && createForm.value[createCapabilityFields[key]]
}

function updateCreatePermission(key: string, checked: CheckboxCheckedState): void {
  if (!isLegalCapability(key)) return
  const enabled = checked === true

  if (key === 'edit') {
    createForm.value.legal_edit = enabled
    if (!enabled) {
      createForm.value.legal_create = false
      createForm.value.legal_delete = false
    }
    return
  }

  if (key === 'create') {
    createForm.value.legal_create = enabled
    if (enabled) createForm.value.legal_edit = true
    else createForm.value.legal_delete = false
    return
  }

  createForm.value.legal_delete = enabled
  if (enabled) {
    createForm.value.legal_create = true
    createForm.value.legal_edit = true
  }
}

function selectedPermissionIsChecked(row: string, key: string): boolean {
  if (row === 'infrastructure')
    return key === 'edit' && (permissionsDraft.value.infrastructure?.edit ?? false)
  if (row === 'instance_wide_legals')
    return key === 'edit' && (permissionsDraft.value.instance_wide_legals?.edit ?? false)
  if (row === 'themes')
    return key === 'create'
      ? (permissionsDraft.value.themes?.install ?? false)
      : key === 'delete'
        ? (permissionsDraft.value.themes?.uninstall ?? false)
        : false
  return isLegalCapability(key) && permissionsDraft.value.legal[key]
}

function updateSelectedPermission(row: string, key: string, checked: CheckboxCheckedState): void {
  if (row === 'infrastructure' && key === 'edit' && permissionsDraft.value.infrastructure) {
    permissionsDraft.value.infrastructure.edit = checked === true
    syncAccountActiveWithPermissions()
    return
  }
  if (
    row === 'instance_wide_legals' &&
    key === 'edit' &&
    permissionsDraft.value.instance_wide_legals
  ) {
    permissionsDraft.value.instance_wide_legals.edit = checked === true
    return
  }
  if (row === 'themes' && permissionsDraft.value.themes) {
    if (key === 'create') permissionsDraft.value.themes.install = checked === true
    if (key === 'delete') permissionsDraft.value.themes.uninstall = checked === true
    return
  }
  if (!isLegalCapability(key)) return
  const enabled = checked === true

  if (key === 'edit') {
    permissionsDraft.value.legal.edit = enabled
    if (!enabled) {
      permissionsDraft.value.legal.create = false
      permissionsDraft.value.legal.delete = false
      if (permissionsDraft.value.instance_wide_legals)
        permissionsDraft.value.instance_wide_legals.edit = false
    }
    syncAccountActiveWithPermissions()
    return
  }

  if (key === 'create') {
    permissionsDraft.value.legal.create = enabled
    if (enabled) permissionsDraft.value.legal.edit = true
    else permissionsDraft.value.legal.delete = false
    syncAccountActiveWithPermissions()
    return
  }

  permissionsDraft.value.legal.delete = enabled
  if (enabled) {
    permissionsDraft.value.legal.create = true
    permissionsDraft.value.legal.edit = true
  }
  syncAccountActiveWithPermissions()
}

function resetCreateForm(): void {
  createForm.value = emptyCreateForm()
}

function selectAccount(accountId: string): void {
  if (accountId === '__new__') {
    resetCreateForm()
    creationMode.value = 'manual'
    createOpen.value = true
    return
  }
  if (createOpen.value) {
    createOpen.value = false
    resetCreateForm()
  }

  const account = accounts.value.find((candidate) => candidate.id === accountId)
  selectedId.value = accountId
  resetPermissionsDraft(account ?? null)
}

function resetPermissionsDraft(account: AccountRecord | null): void {
  permissionsDraft.value = {
    legal: {
      create: account?.global_legal_capabilities.create ?? false,
      edit: account?.global_legal_capabilities.edit ?? false,
      delete: account?.global_legal_capabilities.delete ?? false,
    },
    infrastructure: {
      ...(account?.global_infrastructure_capabilities ?? {
        edit: false,
      }),
    },
    instance_wide_legals: {
      edit: account?.global_instance_wide_legals_capabilities.edit ?? false,
    },
    ...(account?.role === 'owner'
      ? {
          themes: {
            install: account.global_theme_capabilities.install,
            uninstall: account.global_theme_capabilities.uninstall,
          },
        }
      : {}),
    page_access: account?.page_access.map((access) => ({ ...access })) ?? [],
  }
  accountIsActive.value = account?.is_active ?? false
}

function hasPermissionDraft(): boolean {
  if (
    selected.value?.role === 'owner' ||
    Object.values(permissionsDraft.value.legal).some(Boolean) ||
    Object.values(permissionsDraft.value.infrastructure ?? {}).some(Boolean)
  ) {
    return true
  }

  return permissionsDraft.value.page_access.some(
    (access) =>
      access.profile !== 'none' ||
      access.design !== 'none' ||
      access.links !== 'none' ||
      access.support !== 'none' ||
      access.analytics !== 'none' ||
      (access.media ?? 'none') !== 'none' ||
      access.can_change_slug,
  )
}

function syncAccountActiveWithPermissions(): void {
  if (!hasPermissionDraft()) {
    accountIsActive.value = false
  }
}

async function load(showLoading = false) {
  if (showLoading) {
    loading.value = true
  }

  try {
    emailInvitesEnabled.value = false
    const [loadedAccounts, loadedPages, features] = await Promise.all([
      accountsApi.getAccounts(),
      pageApi.getAllPages(),
      getFeatures(),
    ])
    accounts.value = loadedAccounts
    pages.value = loadedPages
    emailInvitesEnabled.value = features.email_invites_feature
    if (!emailInvitesEnabled.value) {
      creationMode.value = 'manual'
    }
    if (!accounts.value.some((account) => account.id === selectedId.value))
      selectedId.value = accounts.value[0]?.id ?? null
    resetPermissionsDraft(selected.value)
  } finally {
    if (showLoading) {
      loading.value = false
    }
  }
}

async function run(action: () => Promise<void>, success: string) {
  busy.value = true
  successToastOpen.value = false
  errorToastOpen.value = false
  successMessage.value = ''
  errorMessage.value = ''
  try {
    await action()
    successMessage.value = success
    successToastOpen.value = true
  } catch (caught: unknown) {
    errorMessage.value =
      quotaErrorMessage(caught) ??
      (caught as { response?: { data?: { message?: string } } }).response?.data?.message ??
      (caught instanceof Error ? caught.message : t('accounts.action_failed'))
    errorToastOpen.value = true
  } finally {
    busy.value = false
  }
}

async function createAccount() {
  await run(async () => {
    const { account_owner_id, ...fields } = createForm.value
    const createdAccount = await accountsApi.createAccount({
      ...fields,
      ...(fields.role === 'employee' ? { account_owner_id } : {}),
    })
    selectedId.value = createdAccount.id
    createOpen.value = false
    resetCreateForm()
    await load()
  }, t('accounts.created'))
}

async function saveAccount() {
  const account = selected.value
  if (!account) return

  await run(async () => {
    await accountsApi.updateAccount(account.id, {
      name: account.name,
      email: account.email,
      is_active: accountIsActive.value,
      ...(replacementPassword.value
        ? {
            password: replacementPassword.value,
            password_confirmation: replacementPasswordConfirmation.value,
          }
        : {}),
    })
    replacementPassword.value = ''
    replacementPasswordConfirmation.value = ''
    await load()
  }, t('accounts.updated'))
}

async function savePermissions() {
  const account = selected.value
  if (!account) return

  await run(async () => {
    try {
      await accountsApi.updateAccountPermissions(account.id, {
        ...permissionsDraft.value,
        account_version: account.account_version,
      })
    } catch (error: unknown) {
      if (isAxiosError(error) && error.response?.status === 409) {
        throw new Error(t('accounts.permissions_conflict'), { cause: error })
      }
      throw error
    }
    await load()
  }, t('accounts.permissions_updated'))
}

async function resetTotp() {
  if (!selected.value) return
  await run(async () => {
    await accountsApi.resetTotp(selected.value!.id)
    await load()
  }, t('accounts.authenticator_reset'))
}

async function clearPasskeys() {
  if (!selected.value) return
  await run(async () => {
    await accountsApi.clearPasskeys(selected.value!.id)
    await load()
  }, t('accounts.passkeys_cleared'))
}

function requestSecurityAction(action: SecurityAction): void {
  pendingSecurityAction.value = action
}

async function confirmSecurityAction(): Promise<void> {
  const action = pendingSecurityAction.value
  if (!action) return

  pendingSecurityAction.value = null

  if (action === 'reset-totp') {
    await resetTotp()
    return
  }

  await clearPasskeys()
}

onMounted(() => load(true))
</script>

<template>
  <div class="settings-content v-stack">
    <PageHeading
      class="settings-page-heading"
      :icon="PhUsers"
      :eyebrow="t('page_heading.administration')"
      :title="t('page_heading.accounts_title')"
      :description="t('page_heading.accounts_desc')"
    />

    <div
      v-if="loading"
      class="settings-loading"
    >
      {{ t('accounts.loading') }}
    </div>
    <div
      v-else
      class="settings-stack"
    >
      <div class="account-toolbar">
        <AccountPicker
          id="account-selection"
          :model-value="createOpen ? '__new__' : (selectedId ?? '')"
          :accounts="accounts"
          :placeholder="createOpen ? t('accounts.draft_name') : t('accounts.select_account')"
          allow-create
          @update:model-value="selectAccount"
        />
        <button
          type="button"
          class="btn btn-primary account-toolbar__create"
          :aria-label="t('accounts.new_account')"
          :title="t('accounts.new_account')"
          :disabled="busy"
          @click="selectAccount('__new__')"
        >
          <PhPlus
            :size="20"
            aria-hidden="true"
          />
        </button>
      </div>
      <div class="account-content">
        <div
          v-if="createOpen || selected"
          class="account-detail"
        >
          <Transition
            name="collapse"
            mode="out-in"
          >
            <BorderHeadingCard
              as="section"
              :title="t('accounts.create_title')"
              :description="t('accounts.create_help')"
              grouped
              v-if="createOpen"
              key="create-account"
              class="account-card"
            >
              <TabsRoot
                v-model="creationMode"
                class="creation-tabs"
              >
                <TabsList
                  class="wizard-tabs"
                  :aria-label="t('accounts.creation_method')"
                >
                  <TabsTrigger
                    value="manual"
                    class="wizard-tab"
                    >{{ t('accounts.manual') }}</TabsTrigger
                  >
                  <div class="wizard-tab-tooltip">
                    <DisabledReasonTooltip
                      :reason="
                        !emailInvitesEnabled ? t('global_settings.invites_unavailable') : null
                      "
                    >
                      <TabsTrigger
                        value="email"
                        class="wizard-tab"
                        :disabled="!emailInvitesEnabled"
                        >{{ t('accounts.email') }}</TabsTrigger
                      >
                    </DisabledReasonTooltip>
                  </div>
                </TabsList>
                <Transition
                  name="collapse"
                  mode="out-in"
                >
                  <TabsContent
                    v-if="creationMode === 'manual'"
                    value="manual"
                    class="creation-panel"
                  >
                    <AccountRoleFields
                      v-model:role="createForm.role"
                      v-model:account-owner-id="createForm.account_owner_id"
                      :accounts="accounts"
                    />
                    <div class="form-grid">
                      <div class="form-field">
                        <label
                          class="madlink-dense-label"
                          for="create-account-name"
                          >{{ t('accounts.name') }}</label
                        >
                        <input
                          id="create-account-name"
                          v-model="createForm.name"
                          autocomplete="name"
                        />
                      </div>
                      <div class="form-field">
                        <label
                          class="madlink-dense-label"
                          for="create-account-email"
                          >{{ t('accounts.email') }}</label
                        >
                        <input
                          id="create-account-email"
                          v-model="createForm.email"
                          type="email"
                          autocomplete="email"
                        />
                      </div>
                    </div>
                    <div class="form-grid">
                      <div class="form-field">
                        <label
                          class="madlink-dense-label"
                          for="create-account-password"
                          >{{ t('accounts.password') }}</label
                        >
                        <input
                          id="create-account-password"
                          v-model="createForm.password"
                          type="password"
                          autocomplete="new-password"
                        />
                      </div>
                      <div class="form-field">
                        <label
                          class="madlink-dense-label"
                          for="create-account-password-confirmation"
                          >{{ t('accounts.confirm_password') }}</label
                        >
                        <input
                          id="create-account-password-confirmation"
                          v-model="createForm.password_confirmation"
                          type="password"
                          autocomplete="new-password"
                        />
                      </div>
                    </div>
                    <PermissionsTable
                      :action-label="t('accounts.permission_actions')"
                      :columns="legalPermissionColumns"
                      :rows="legalPermissionRows"
                    >
                      <template #cell="{ row, column }">
                        <CheckboxRoot
                          :id="`create-legal-${column.key}`"
                          class="permission-checkbox"
                          :model-value="createPermissionIsChecked(column.key)"
                          :aria-label="`${row.label}: ${column.label}`"
                          @update:model-value="updateCreatePermission(column.key, $event)"
                        >
                          <CheckboxIndicator class="permission-checkbox__indicator"
                            ><PhCheck :size="14"
                          /></CheckboxIndicator>
                        </CheckboxRoot>
                      </template>
                    </PermissionsTable>

                    <button
                      class="btn btn-primary"
                      :disabled="
                        busy || (createForm.role === 'employee' && !createForm.account_owner_id)
                      "
                      @click="createAccount"
                    >
                      {{ t('accounts.create_account') }}
                    </button>
                  </TabsContent>
                  <TabsContent
                    v-else
                    value="email"
                    class="creation-panel"
                  >
                    <InvitationManagement
                      :show-list="false"
                      standalone-form
                      @created="run(load, t('invitations.sent'))"
                      @changed="load()"
                    />
                  </TabsContent>
                </Transition>
              </TabsRoot>
            </BorderHeadingCard>

            <section
              v-else-if="selected"
              :key="selected.id"
              class="card account-card card--border-heading"
            >
              <div class="account-heading card-border-heading">
                <div>
                  <h2 class="section-title">
                    {{ selected.name }}
                  </h2>
                  <div class="section-desc">
                    {{ t(`accounts.roles.${selected.role}`) }}
                    <span v-if="selectedOwner">
                      ·
                      <i18n-t
                        keypath="accounts.belongs_to"
                        tag="span"
                      >
                        <template #owner>
                          <em>
                            {{ selectedOwner.name }}
                          </em>
                        </template>
                      </i18n-t>
                    </span>
                  </div>
                </div>
                <div
                  class="account-heading__status"
                  :class="{ active: accountIsActive }"
                >
                  <label for="account-active-switch">{{
                    accountIsActive ? t('accounts.enabled') : t('accounts.disabled')
                  }}</label>
                  <MadlinkSwitch
                    id="account-active-switch"
                    v-model="accountIsActive"
                    success
                    :disabled="busy || selected.role === 'superadmin' || !hasPermissionDraft()"
                    :aria-label="t('accounts.account_status')"
                  />
                </div>
              </div>
              <div class="form-grid">
                <div class="form-field">
                  <label
                    class="madlink-dense-label"
                    for="account-name"
                    >{{ t('accounts.name') }}</label
                  >
                  <input
                    id="account-name"
                    v-model="selected.name"
                  />
                </div>
                <div class="form-field">
                  <label
                    class="madlink-dense-label"
                    for="account-email"
                    >{{ t('accounts.email') }}</label
                  >
                  <input
                    id="account-email"
                    v-model="selected.email"
                    type="email"
                  />
                </div>
              </div>
              <form
                class="form-grid"
                @submit.prevent="saveAccount"
              >
                <input
                  type="text"
                  name="username"
                  autocomplete="username"
                  :value="selected.email"
                  hidden
                  readonly
                />
                <div class="form-field">
                  <label
                    class="madlink-dense-label"
                    for="account-password"
                    >{{ t('accounts.new_password') }}</label
                  >
                  <input
                    id="account-password"
                    name="new-password"
                    v-model="replacementPassword"
                    type="password"
                    autocomplete="new-password"
                    :placeholder="t('accounts.password_optional')"
                  />
                </div>
                <div class="form-field">
                  <label
                    class="madlink-dense-label"
                    for="account-password-confirmation"
                    >{{ t('accounts.confirm_new_password') }}</label
                  >
                  <input
                    id="account-password-confirmation"
                    name="new-password-confirmation"
                    v-model="replacementPasswordConfirmation"
                    type="password"
                    autocomplete="new-password"
                  />
                </div>
              </form>
              <div class="account-actions">
                <div class="account-actions__secondary">
                  <DropdownMenuRoot>
                    <DropdownMenuTrigger as-child>
                      <button
                        class="btn btn-secondary"
                        type="button"
                        :disabled="
                          busy ||
                          (!selected.authentication_methods.totp &&
                            !selected.authentication_methods.passkeys)
                        "
                      >
                        {{ t('accounts.security_actions') }}
                        <PhCaretDown
                          :size="16"
                          aria-hidden="true"
                        />
                      </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuPortal>
                      <DropdownMenuContent
                        class="account-security-menu"
                        :side-offset="8"
                        align="end"
                      >
                        <DropdownMenuLabel class="account-security-menu__label">
                          {{ t('accounts.security_actions') }}
                        </DropdownMenuLabel>
                        <DropdownMenuSeparator class="account-security-menu__separator" />
                        <DropdownMenuItem
                          as-child
                          :disabled="busy || !selected.authentication_methods.totp"
                        >
                          <button
                            class="account-security-menu__item"
                            type="button"
                            :disabled="busy || !selected.authentication_methods.totp"
                            @click="requestSecurityAction('reset-totp')"
                          >
                            {{ t('accounts.reset_authenticator') }}
                          </button>
                        </DropdownMenuItem>
                        <DropdownMenuItem
                          as-child
                          :disabled="busy || !selected.authentication_methods.passkeys"
                        >
                          <button
                            class="account-security-menu__item"
                            type="button"
                            :disabled="busy || !selected.authentication_methods.passkeys"
                            @click="requestSecurityAction('clear-passkeys')"
                          >
                            {{ t('accounts.clear_passkeys') }}
                          </button>
                        </DropdownMenuItem>
                      </DropdownMenuContent>
                    </DropdownMenuPortal>
                  </DropdownMenuRoot>
                </div>
                <button
                  class="btn btn-primary"
                  :disabled="busy"
                  @click="saveAccount"
                >
                  {{ t('accounts.save_account') }}
                </button>
              </div>
            </section>
          </Transition>

          <Transition name="collapse">
            <AccountLimits
              v-if="!createOpen && selected"
              :key="selected.id"
              :account="selected"
            />
          </Transition>

          <Transition name="collapse">
            <BorderHeadingCard
              as="section"
              :title="t('accounts.global_permissions')"
              :description="t('accounts.permissions_desc')"
              grouped
              v-if="!createOpen && selected?.role !== 'superadmin'"
              class="account-card"
            >
              <PermissionsTable
                :action-label="t('accounts.permission_actions')"
                :columns="legalPermissionColumns"
                :rows="globalPermissionRows"
              >
                <template #cell="{ row, column, disabled, disabledReason }">
                  <DisabledReasonTooltip
                    v-if="
                      (row.key !== 'themes' || column.key !== 'edit') &&
                      ((row.key !== 'infrastructure' && row.key !== 'instance_wide_legals') ||
                        column.key === 'edit')
                    "
                    :reason="disabledReason"
                    reason-as-description
                  >
                    <CheckboxRoot
                      :id="`account-${row.key}-${column.key}`"
                      class="permission-checkbox"
                      :model-value="selectedPermissionIsChecked(row.key, column.key)"
                      :disabled="disabled"
                      :aria-label="`${row.label}: ${column.label}`"
                      @update:model-value="updateSelectedPermission(row.key, column.key, $event)"
                    >
                      <CheckboxIndicator class="permission-checkbox__indicator"
                        ><PhCheck :size="14"
                      /></CheckboxIndicator>
                    </CheckboxRoot>
                  </DisabledReasonTooltip>
                </template>
              </PermissionsTable>

              <!--              <div class="madlink-seperator" aria-hidden="true"></div>-->

              <Transition name="collapse">
                <div
                  v-if="selected?.role === 'employee'"
                  class="account-card"
                >
                  <PageGrantEditor
                    v-model="permissionsDraft.page_access"
                    :pages="grantablePages"
                    :disabled="busy"
                    @update:model-value="syncAccountActiveWithPermissions"
                  />
                </div>
              </Transition>
              <button
                class="btn btn-primary"
                :disabled="busy"
                @click="savePermissions"
              >
                {{ t('accounts.save_permissions') }}
              </button>
            </BorderHeadingCard>
          </Transition>

          <Transition name="collapse">
            <AccountMembershipCard
              v-if="!createOpen && selected?.role === 'employee'"
              :key="selected.id"
              :account="selected"
              :accounts="accounts"
              @changed="load()"
            />
          </Transition>
          <Transition name="collapse">
            <AccountDeletionCard
              v-if="!createOpen && selected && selected.role !== 'superadmin'"
              :key="selected.id"
              :account="selected"
              @deleted="run(load, t('accounts.deleted'))"
            />
          </Transition>
        </div>
      </div>
    </div>
    <SuccessToast
      v-model:open="successToastOpen"
      :msg="successMessage"
    />
    <ErrorToast
      v-model:open="errorToastOpen"
      :msg="errorMessage"
    />
    <ConfirmDialog
      :open="pendingSecurityAction !== null"
      :title="securityConfirmationTitle"
      :description="securityConfirmationDescription"
      :confirm-text="securityConfirmationButton"
      :loading="busy"
      danger
      @update:open="
        (open) => {
          if (!open) pendingSecurityAction = null
        }
      "
      @confirm="confirmSecurityAction"
      @cancel="pendingSecurityAction = null"
    />
  </div>
</template>

<style scoped>
.account-toolbar__create {
  flex-shrink: 0;
  align-self: stretch;
  justify-content: center;
  width: 48px;
  padding: 8px;
}
.creation-tabs,
.creation-panel {
  display: grid;
  gap: 16px;
  min-width: 0;
}
.wizard-tabs {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 4px;
  padding: 4px;
  border-radius: var(--radius-sm);
  background: var(--muted);
}
.wizard-tab {
  width: 100%;
  min-width: 0;
  padding: 9px 14px;
  border: 0;
  border-radius: var(--radius-sm);
  color: var(--muted-foreground);
  background: transparent;
  font: inherit;
  cursor: pointer;
}
.wizard-tab[data-state='active'] {
  color: var(--foreground);
  background: var(--card);
}
.wizard-tab-tooltip {
  min-width: 0;
}
.wizard-tab-tooltip :deep(.disabled-reason) {
  width: 100%;
}
.wizard-tab:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}
.wizard-tab:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 2px;
}
.creation-panel :deep(.invitation-management) {
  padding: 0;
  border: 0;
  box-shadow: none;
}

.settings-content {
  width: 100%;
  max-width: 980px;
  min-width: 0;
  margin-inline: auto;
}
.settings-page-heading {
  width: 100%;
  max-width: 980px;
}
.settings-stack {
  display: grid;
  width: 100%;
  max-width: 980px;
  gap: 12px;
  margin-inline: auto;
}
.settings-loading {
  color: var(--muted-foreground);
}
.account-toolbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}
.account-toolbar__select {
  flex: 1;
  min-width: 0;
}
.account-toolbar__select :deep(.madlink-select-field__trigger),
.account-toolbar > .btn {
  min-height: 48px;
}
.account-toolbar > .btn {
  flex-shrink: 0;
}
.account-toolbar__select :deep(.madlink-select-field__trigger) {
  gap: 12px;
}
.account-toolbar__select :deep(.madlink-select-field__trigger > span:first-child) {
  flex: 1;
  min-width: 0;
}
.account-card {
  display: grid;
  gap: 12px;
}
.account-card > .btn,
.creation-panel > .btn {
  justify-self: end;
  width: fit-content;
}
.form-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px 12px;
}
.permission-checkbox {
  display: inline-flex;
  width: 22px;
  height: 22px;
  padding: 0;
  align-items: center;
  justify-content: center;
  vertical-align: middle;
  color: var(--primary-foreground);
  border: 1px solid var(--ring);
  border-radius: 5px;
  background: var(--muted);
  cursor: pointer;
  outline: none;
  transition:
    background-color var(--transition),
    border-color var(--transition),
    box-shadow var(--transition);
}
.permission-checkbox[data-state='checked'] {
  border-color: var(--primary);
  background: var(--primary);
}
.permission-checkbox:focus-visible {
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--primary) 28%, transparent);
}
.permission-checkbox:disabled {
  cursor: not-allowed;
  opacity: 0.5;
}
.permission-checkbox__indicator {
  font-size: 14px;
  font-weight: 800;
  line-height: 1;
}
.account-content {
  min-width: 0;
}
.account-detail {
  display: grid;
  gap: 14px;
  min-width: 0;
}
.account-heading {
  display: flex;
  justify-content: space-between;
  gap: 12px;
}
.account-heading__status {
  display: flex;
  align-self: start;
  align-items: center;
  gap: 8px;
}
.account-heading__status {
  color: var(--muted-foreground);
  font-size: 12px;
  font-weight: 600;
}
.account-heading__status.active {
  color: var(--success);
}
.account-heading__status-dot {
  width: 8px;
  height: 8px;
  border-radius: 999px;
  background: currentColor;
}
.page-grant-picker {
  width: min(420px, 100%);
}
.page-permissions {
  min-width: 0;
}
.account-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px 14px;
  padding-top: 14px;
  border-top: 1px solid var(--border);
}
.account-actions > .btn-primary {
  margin-inline-start: auto;
}
.account-actions__secondary {
  display: flex;
  align-items: center;
  gap: 8px;
}
.account-actions__danger {
  display: flex;
  margin-left: auto;
  padding-left: 14px;
  border-left: 1px solid var(--border);
}
.account-actions__danger .btn-danger {
  color: var(--destructive);
  border: 1px solid color-mix(in srgb, var(--destructive) 58%, var(--border));
  background: transparent;
}
.account-actions__danger .btn-danger:hover:not(:disabled) {
  color: var(--destructive-foreground);
  background: var(--destructive);
}
.account-actions__hint {
  color: var(--muted-foreground);
  font-size: 12px;
}
:global(.account-security-menu) {
  z-index: 50;
  min-width: 224px;
  padding: 6px;
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
  background: var(--card);
  box-shadow: 0 14px 30px color-mix(in srgb, #000 28%, transparent);
}
:global(.account-security-menu__label) {
  display: block;
  padding: 6px 8px;
  color: var(--muted-foreground);
  font-family: var(--font-sans);
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.05em;
  text-transform: uppercase;
}
:global(.account-security-menu__separator) {
  height: 1px;
  margin: 4px 0;
  background: var(--border);
}
:global(.account-security-menu__item) {
  display: flex;
  width: 100%;
  padding: 8px;
  color: var(--foreground);
  border-radius: calc(var(--radius-sm) - 2px);
  font: inherit;
  font-size: 13px;
  text-align: left;
  outline: none;
}
:global(.account-security-menu__item[data-highlighted]) {
  background: var(--muted);
}
:global(.account-security-menu__item:disabled) {
  cursor: not-allowed;
  opacity: 0.5;
}
@media (max-width: 760px) {
  .form-grid,
  .scope-grid {
    grid-template-columns: 1fr;
  }
  .account-actions__danger {
    width: 100%;
    margin-left: 0;
    padding-top: 10px;
    padding-left: 0;
    border-top: 1px solid var(--border);
    border-left: 0;
  }
}
@media (max-width: 480px) {
  .account-toolbar {
    gap: 8px;
  }
  .account-toolbar__select :deep(.madlink-select-field__trigger) {
    padding-inline: 9px;
  }
  :global(.account-choice) {
    column-gap: 6px;
  }
}
</style>
