<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { AccountRecord } from '@/api/accounts'
import MadlinkSelectField from '@/components/ui/MadlinkSelectField.vue'

const props = defineProps<{ accounts: AccountRecord[] }>()
const role = defineModel<'owner' | 'employee'>('role', { required: true })
const accountOwnerId = defineModel<string>('accountOwnerId', { required: true })
const { t } = useI18n()
const roles = computed(() => [
  { value: 'owner', label: t('accounts.roles.owner') },
  { value: 'employee', label: t('accounts.roles.employee') },
])
const owners = computed(() =>
  props.accounts
    .filter((account) => account.role !== 'employee')
    .map((account) => ({ value: account.id, label: `${account.name} · ${account.email}` })),
)
</script>

<template>
  <div class="role-fields">
    <MadlinkSelectField
      id="create-account-role"
      v-model="role"
      :label="t('accounts.role')"
      :placeholder="t('accounts.role')"
      :options="roles"
    />
    <Transition name="collapse">
      <MadlinkSelectField
        v-if="role === 'employee'"
        id="create-account-owner"
        v-model="accountOwnerId"
        :label="t('accounts.account_owner')"
        :placeholder="t('accounts.select_owner')"
        :options="owners"
      />
    </Transition>
  </div>
</template>

<style scoped>
.role-fields {
  display: grid;
  gap: 12px;
}
</style>
