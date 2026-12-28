<script setup lang="ts">
import MadlinkSwitch from '@/components/ui/MadlinkSwitch.vue'
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AccountPicker from './AccountPicker.vue'
import PageGrantEditor from './PageGrantEditor.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import SuccessToast from '@/components/ui/SuccessToast.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
import * as api from '@/api/employees'
import { getAllPages } from '@/api/page'
import { getAccountQuota, type AccountQuota } from '@/api/quota'
import { useAuthStore } from '@/stores/auth'
import type { PageAccessRecord } from '@/api/accounts'
import type { Page } from '@/types'
const { t } = useI18n()
const auth = useAuthStore()
const employees = ref<api.EmployeeRecord[]>([])
const pages = ref<Page[]>([])
const quota = ref<AccountQuota | null>(null)
const selectedId = ref('')
const grants = ref<PageAccessRecord[]>([])
const active = ref(false)
const busy = ref(false)
const loading = ref(true)
const confirmDelete = ref(false)
const success = ref(false)
const error = ref(false)
const message = ref('')
const selected = computed(() =>
  employees.value.find((employee) => employee.id === selectedId.value),
)
const ownPages = computed(() => pages.value.filter((page) => page.owner_user_id === auth.user?.id))
watch(selected, (employee) => {
  grants.value = employee?.page_access.map((grant) => ({ ...grant })) ?? []
  active.value = employee?.is_active ?? false
})
async function load(): Promise<void> {
  const [items, available, snapshot] = await Promise.all([
    api.getEmployees(),
    getAllPages(),
    getAccountQuota(),
  ])
  employees.value = items
  pages.value = available
  quota.value = snapshot
  if (!items.some((item) => item.id === selectedId.value)) selectedId.value = items[0]?.id ?? ''
}
async function run(action: () => Promise<void>, successMessage: () => string): Promise<void> {
  busy.value = true
  success.value = false
  error.value = false
  try {
    await action()
    await load()
    message.value = successMessage()
    success.value = true
  } catch (caught: unknown) {
    const response = (
      caught as { response?: { status?: number; data?: { errors?: Record<string, unknown> } } }
    ).response
    message.value = response?.data?.errors?.is_active
      ? t('sharing.no_capability')
      : response?.status === 422
        ? t('sharing.invalid_permissions')
        : response?.status === 403
          ? t('sharing.denied')
          : response?.status === 409
            ? t('accounts.permissions_conflict')
            : t('accounts.action_failed')
    error.value = true
  } finally {
    busy.value = false
  }
}
function saveEmployee(): void {
  const employee = selected.value
  if (!employee) return
  // Sending an unchanged state would refuse the withdrawal of the last right.
  const desiredActive = active.value === employee.is_active ? undefined : active.value
  const permissions = grants.value.map((grant) => ({ ...grant }))
  void run(
    () =>
      api.saveEmployeePermissions(
        employee.id,
        employee.account_version,
        permissions,
        desiredActive,
      ),
    () =>
      desiredActive === undefined && employee.is_active && selected.value?.is_active === false
        ? t('sharing.disabled_without_rights')
        : t('accounts.updated'),
  )
}
function remove(): void {
  confirmDelete.value = false
  if (selected.value) void run(() => api.deleteEmployee(selectedId.value), () => t('accounts.deleted'))
}
onMounted(async () => {
  try {
    await load()
  } catch {
    message.value = t('accounts.action_failed')
    error.value = true
  } finally {
    loading.value = false
  }
})
</script>
<template>
  <div class="sharing-stack">
    <Transition
      name="collapse"
      mode="out-in"
    >
      <p
        v-if="loading"
        class="section-desc"
      >
        {{ t('accounts.loading') }}
      </p>
      <section
        v-else
        class="card employee-management card--border-heading"
      >
        <header class="employee-management__header card-border-heading">
          <h2 class="section-title">{{ t('sharing.manage_employees') }}</h2>
          <Transition name="collapse">
            <div
              v-if="quota"
              class="employee-count"
            >
              {{ t('sharing.employees') }}: {{ quota.quotas.employees.usage }} /
              {{ quota.quotas.employees.limit ?? '∞' }}
            </div>
          </Transition>
        </header>
        <label
          for="employee-selection"
          class="madlink-dense-label"
          >{{ t('sharing.select_employee') }}</label
        >
        <div class="employee-toolbar">
          <AccountPicker
            id="employee-selection"
            v-model="selectedId"
            :accounts="employees"
            :placeholder="t('sharing.select_employee')"
            :disabled="busy || employees.length === 0"
          />
          <Transition name="collapse">
            <div
              v-if="selected"
              class="employee-status"
              :class="{ 'employee-status--active': active }"
            >
              <label for="employee-active">{{
                active ? t('accounts.enabled') : t('accounts.disabled')
              }}</label>
              <MadlinkSwitch
                id="employee-active"
                v-model="active"
                success
                :disabled="busy"
              />
            </div>
          </Transition>
        </div>

        <Transition name="collapse">
          <p
            v-if="employees.length === 0"
            class="section-desc"
          >
            {{ t('sharing.empty') }}
          </p>
        </Transition>
        <Transition name="collapse">
          <div
            v-if="selected"
            :key="selected.id"
            class="employee-detail"
          >
            <PageGrantEditor
              v-model="grants"
              :pages="ownPages"
              :disabled="busy"
            />
            <footer class="employee-actions">
              <div class="employee-actions__save">
                <button
                  class="btn btn-primary"
                  :disabled="busy"
                  @click="saveEmployee"
                >
                  {{ t('accounts.save_account') }}
                </button>
              </div>
              <div class="employee-actions__danger">
                <button
                  class="btn btn-danger"
                  :disabled="busy"
                  @click="confirmDelete = true"
                >
                  {{ t('sharing.delete_employee') }}
                </button>
              </div>
            </footer>
          </div>
        </Transition>
      </section>
    </Transition>
    <SuccessToast
      v-model:open="success"
      :msg="message"
    />
    <ErrorToast
      v-model:open="error"
      :msg="message"
    />
    <ConfirmDialog
      v-model:open="confirmDelete"
      :title="t('sharing.delete_employee')"
      :description="t('sharing.delete_description')"
      :confirm-text="t('sharing.delete_employee')"
      :loading="busy"
      danger
      @confirm="remove"
      @cancel="confirmDelete = false"
    />
  </div>
</template>
<style scoped>
.sharing-stack {
  display: grid;
  gap: 12px;
  min-width: 0;
}
.employee-management,
.employee-detail {
  display: grid;
  gap: 16px;
  min-width: 0;
}
.employee-management {
  padding: 16px;
}
.employee-management__header,
.employee-toolbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
}
.employee-toolbar :deep(.account-toolbar__select) {
  flex: 1;
  min-width: 0;
}
.employee-count {
  color: var(--muted-foreground);
  font-size: 12px;
  flex-shrink: 0;
}
.employee-status {
  display: flex;
  gap: 8px;
  align-items: center;
  color: var(--muted-foreground);
  font-size: 12px;
  flex-shrink: 0;
}
.employee-status--active {
  color: var(--success);
}
.employee-actions {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 16px;
  border-top: 1px solid var(--border);
  padding-top: 14px;
}
.employee-actions__save {
  display: flex;
  flex-wrap: wrap;
  gap: 14px;
}
.employee-actions__danger {
  border-left: 1px solid var(--border);
  padding-left: 14px;
  margin-left: auto;
}
.employee-actions__danger .btn-danger {
  color: var(--destructive);
  border: 1px solid color-mix(in srgb, var(--destructive) 58%, var(--border));
  background: transparent;
}
.employee-actions__danger .btn-danger:hover:not(:disabled) {
  color: var(--destructive-foreground);
  background: var(--destructive);
}
@media (max-width: 640px) {
  .employee-management__header {
    flex-wrap: wrap;
  }
  .employee-toolbar {
    gap: 8px;
  }
  .employee-status {
    flex-direction: column;
    gap: 4px;
  }
  .employee-actions__danger {
    border-left: 0;
    padding-left: 0;
  }
}
</style>
