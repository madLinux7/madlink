<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import { computed, ref, watch } from 'vue'
import { moveEmployee } from '@/api/ownership'
import AccountPicker from './AccountPicker.vue'
import { useI18n } from 'vue-i18n'
import type { AccountRecord } from '@/api/accounts'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import SuccessToast from '@/components/ui/SuccessToast.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
import { useActionFeedback } from '@/composables/useActionFeedback'
const props = defineProps<{ account: AccountRecord; accounts: AccountRecord[] }>()
const emit = defineEmits<{ changed: [] }>()
const { t } = useI18n()
const ownerId = ref('')
const confirmOpen = ref(false)
const { busy, run, successMessage, errorMessage, successToastOpen, errorToastOpen } =
  useActionFeedback()
const owners = computed(() =>
  props.accounts.filter(
    (account) => account.role !== 'employee' && account.id !== props.account.account_owner_id,
  ),
)
watch(
  () => props.account.account_owner_id,
  () => {
    ownerId.value = ''
    confirmOpen.value = false
  },
)
async function confirm() {
  confirmOpen.value = false
  if (await run(() => moveEmployee(props.account.id, ownerId.value), t('ownership.moved'))) {
    ownerId.value = ''
    emit('changed')
  }
}
</script>
<template>
  <BorderHeadingCard
    as="section"
    :title="t('ownership.move_employee')"
    class="account-card membership-card"
  >
    <p class="section-desc">{{ t('ownership.move_warning') }}</p>
    <AccountPicker
      id="membership-owner"
      v-model="ownerId"
      :accounts="owners"
      :placeholder="t('ownership.choose_owner')"
      :disabled="busy"
    />
    <button
      class="btn btn-secondary"
      :disabled="busy || !ownerId"
      @click="confirmOpen = true"
    >
      {{ t('ownership.move_employee') }}
    </button>
    <ConfirmDialog
      :open="confirmOpen"
      :title="t('ownership.move_employee')"
      :description="t('ownership.move_warning')"
      :loading="busy"
      @update:open="confirmOpen = $event"
      @confirm="confirm"
    />
    <SuccessToast
      v-model:open="successToastOpen"
      :msg="successMessage"
    />
    <ErrorToast
      v-model:open="errorToastOpen"
      :msg="errorMessage"
    />
  </BorderHeadingCard>
</template>
<style scoped>
.membership-card {
  display: grid;
  gap: 12px;
  min-width: 0;
}
.btn {
  justify-self: end;
  width: fit-content;
  max-width: 100%;
}
</style>
