<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import { computed, ref, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { isAxiosError } from 'axios'
import {
  getAccountQuota,
  updateLimits,
  quotaKeys,
  type AccountQuota,
  type LimitOverrides,
  type QuotaKey,
  type QuotaMode,
} from '@/api/quota'
import type { AccountRecord } from '@/api/accounts'
import AccountQuotaSummary from './AccountQuotaSummary.vue'
import MadlinkSelectField from '@/components/ui/MadlinkSelectField.vue'
import ByteInput from '@/components/ui/ByteInput.vue'
import SuccessToast from '@/components/ui/SuccessToast.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
import { bytesToHumanReadable } from '@/utils/bytesToHumanReadable'

const props = defineProps<{ account: AccountRecord }>()
const { t, n } = useI18n()
const quota = ref<AccountQuota | null>(null)
const error = ref('')
const busy = ref(false)
const successToastOpen = shallowRef(false)
const errorToastOpen = shallowRef(false)
const draft = ref<Record<QuotaKey, { mode: QuotaMode; value: number }>>({
  pages: { mode: 'inherit', value: 0 },
  links: { mode: 'inherit', value: 0 },
  storage_bytes: { mode: 'inherit', value: 0 },
  employees: { mode: 'inherit', value: 0 },
})
function defaultValue(key: QuotaKey): string {
  const value = quota.value?.quotas[key].default_limit ?? 0
  return key === 'storage_bytes' ? bytesToHumanReadable(value) : n(value)
}
const modes = computed(
  () =>
    Object.fromEntries(
      quotaKeys.map((key) => [
        key,
        (['inherit', 'custom', 'unlimited'] as const).map((value) => ({
          value,
          label:
            value === 'inherit'
              ? `${t('quota.modes.inherit')} (${defaultValue(key)})`
              : t(`quota.modes.${value}`),
        })),
      ]),
    ) as Record<QuotaKey, { value: QuotaMode; label: string }[]>,
)
const editable = computed(() => props.account.role === 'owner')
let loadVersion = 0
function populate(state: AccountQuota) {
  quota.value = state
  for (const key of quotaKeys)
    draft.value[key] = { mode: state.quotas[key].mode, value: state.quotas[key].limit ?? 0 }
}
watch(
  () => [props.account.id, props.account.account_owner_id] as const,
  async () => {
    const version = ++loadVersion
    quota.value = null
    error.value = ''
    successToastOpen.value = false
    errorToastOpen.value = false
    busy.value = true
    try {
      const state = await getAccountQuota(props.account.account_owner_id ?? props.account.id)
      if (version === loadVersion) populate(state)
    } catch {
      if (version === loadVersion) {
        error.value = t('quota.load_failed')
        errorToastOpen.value = true
      }
    } finally {
      if (version === loadVersion) busy.value = false
    }
  },
  { immediate: true },
)
async function save() {
  const version = loadVersion
  const accountId = props.account.id
  const limits: LimitOverrides = {}
  for (const key of quotaKeys) {
    const item = draft.value[key]
    limits[key] =
      item.mode === 'custom' ? { mode: item.mode, value: item.value } : { mode: item.mode }
  }
  busy.value = true
  error.value = ''
  successToastOpen.value = false
  errorToastOpen.value = false
  try {
    const state = await updateLimits(accountId, limits)
    if (version === loadVersion) {
      populate(state)
      successToastOpen.value = true
    }
  } catch (caught: unknown) {
    if (version === loadVersion) {
      error.value = isAxiosError(caught)
        ? (caught.response?.data?.message ?? t('quota.save_failed'))
        : t('quota.save_failed')
      errorToastOpen.value = true
    }
  } finally {
    if (version === loadVersion) busy.value = false
  }
}
</script>

<template>
  <BorderHeadingCard
    as="section"
    :title="t('quota.title')"
    class="limits-card"
    :aria-busy="busy"
  >
    <Transition name="collapse"
      ><p
        v-if="account.role === 'employee'"
        class="section-desc"
      >
        {{ t('quota.shared_employee') }}
      </p></Transition
    >
    <Transition name="collapse"
      ><p
        v-if="account.role === 'superadmin'"
        class="section-desc"
      >
        {{ t('quota.fixed_superadmin') }}
      </p></Transition
    >
    <Transition name="collapse"
      ><AccountQuotaSummary
        v-if="quota"
        :quota="quota"
    /></Transition>
    <Transition name="collapse">
      <form
        v-if="quota && editable"
        class="limits-form"
        @submit.prevent="save"
      >
        <div
          v-for="key in quotaKeys"
          :key="key"
          class="limit-field"
        >
          <MadlinkSelectField
            :id="`limit-${key}`"
            v-model="draft[key].mode"
            :label="t(`quota.names.${key}`)"
            :placeholder="t(`quota.names.${key}`)"
            :options="modes[key]"
            :disabled="busy"
          >
            <template #value="{ option }">
              <span v-if="option?.value === 'inherit'"
                >{{ t('quota.modes.inherit') }} (<strong>{{ defaultValue(key) }}</strong
                >)</span
              >
              <span v-else>{{ option?.label }}</span>
            </template>
            <template #option="{ option }">
              <span v-if="option.value === 'inherit'"
                >{{ t('quota.modes.inherit') }} (<strong>{{ defaultValue(key) }}</strong
                >)</span
              >
              <span v-else>{{ option.label }}</span>
            </template>
          </MadlinkSelectField>
          <Transition name="collapse">
            <div
              v-if="draft[key].mode === 'custom'"
              class="custom-limit"
            >
              <div class="form-field">
                <label :for="`limit-value-${key}`">{{ t('quota.custom_value') }}</label>
                <ByteInput
                  v-if="key === 'storage_bytes'"
                  :key="account.id"
                  :id="`limit-value-${key}`"
                  v-model="draft[key].value"
                  :disabled="busy"
                />
                <input
                  v-else
                  :id="`limit-value-${key}`"
                  v-model.number="draft[key].value"
                  type="number"
                  min="0"
                  max="9007199254740991"
                  step="1"
                  required
                  :disabled="busy"
                />
              </div>
            </div>
          </Transition>
        </div>
        <button
          class="btn btn-primary"
          type="submit"
          :disabled="busy"
        >
          {{ t('quota.save') }}
        </button>
      </form>
    </Transition>
    <SuccessToast
      v-model:open="successToastOpen"
      :msg="t('quota.saved')"
    />
    <ErrorToast
      v-model:open="errorToastOpen"
      :msg="error"
    />
  </BorderHeadingCard>
</template>

<style scoped>
.limits-card,
.limit-field {
  display: grid;
  gap: 12px;
  min-width: 0;
}
.limits-form {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 16px;
}
.limits-form > button {
  justify-self: end;
  width: fit-content;
  grid-column: 1 / -1;
}
.custom-limit {
  display: grid;
  gap: 12px;
}
p {
  margin: 0;
}
@media (max-width: 760px) {
  .limits-form {
    grid-template-columns: 1fr;
  }
}
</style>
