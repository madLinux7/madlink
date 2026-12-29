<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import { PhCheck, PhQuestion } from '@phosphor-icons/vue'
import {
  computed,
  onMounted,
  ref,
  shallowRef,
  useTemplateRef,
  type ComponentPublicInstance,
} from 'vue'
import { useI18n } from 'vue-i18n'
import { CheckboxRoot, CheckboxIndicator } from 'reka-ui'

import LegalManagementDialogs from './LegalManagementDialogs.vue'
import UtmConsentHelpDialog from './UtmConsentHelpDialog.vue'
import { useAuthStore } from '@/stores/auth'
import GlobalMediaLimitsForm from './GlobalMediaLimitsForm.vue'
import MadlinkMatrixTable from '@/components/ui/MadlinkMatrixTable.vue'
import DisabledReasonTooltip from '@/components/ui/DisabledReasonTooltip.vue'
import SuccessToast from '@/components/ui/SuccessToast.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
import { useActionFeedback } from '@/composables/useActionFeedback'
import {
  getGlobalSettings,
  getLegalManagementImpact,
  type LegalManagementImpactPage,
  saveGlobalSettings,
  type FeatureFlags,
  type FeatureKey,
  type GlobalSettings,
} from '@/api/globalSettings'
const { t } = useI18n()
const state = ref<GlobalSettings | null>(null)
const draft = ref<FeatureFlags>({
  forgot_password_feature: false,
  email_invites_feature: false,
  central_legal_text_management: false,
  strict_eu_compliance_mode: false,
  mcp_server: false,
})
const loading = shallowRef(true)
const { busy, run, successMessage, errorMessage, successToastOpen, errorToastOpen } =
  useActionFeedback()
const keys: FeatureKey[] = [
  'forgot_password_feature',
  'email_invites_feature',
  'central_legal_text_management',
  'strict_eu_compliance_mode',
  'mcp_server',
]
const rows = computed(() => keys.map((key) => ({ key, label: t(`global_settings.${key}`) })))
const columns = computed(() => [{ key: 'enabled', label: t('global_settings.enabled') }])
const reason = computed(() =>
  state.value?.lock_reason ? t(`global_settings.${state.value.lock_reason}`) : null,
)
const disabled = computed(() => loading.value || busy.value || impactLoading.value)
const helpOpen = shallowRef(false)
const impactOpen = shallowRef(false)
const helpTrigger = useTemplateRef<HTMLButtonElement>('helpTrigger')
const impactTrigger = shallowRef<HTMLElement | null>(null)
function setImpactTrigger(element: Element | ComponentPublicInstance | null) {
  const target = element && '$el' in element ? element.$el : element
  impactTrigger.value = target instanceof HTMLElement ? target : null
}
const impactLoading = shallowRef(false)
const impactPages = ref<LegalManagementImpactPage[]>([])
function rowDisabled(key: string) {
  return disabled.value || (['forgot_password_feature', 'email_invites_feature'].includes(key) && !state.value?.mail_available)
}
const dirty = computed(
  () => state.value && keys.some((key) => draft.value[key] !== state.value?.stored[key]),
)
async function setDraft(key: string, value: boolean | 'indeterminate') {
  if (!keys.includes(key as FeatureKey) || rowDisabled(key)) return
  if (
    key === 'central_legal_text_management' &&
    draft.value.central_legal_text_management &&
    value !== true
  ) {
    impactLoading.value = true
    try {
      impactPages.value = await getLegalManagementImpact()
      impactOpen.value = true
    } catch {
      errorMessage.value = t('global_settings.legal_impact_failed')
      errorToastOpen.value = true
    } finally {
      impactLoading.value = false
    }
    return
  }
  draft.value[key as FeatureKey] = value === true
}
function confirmDisable() {
  draft.value.central_legal_text_management = false
  impactOpen.value = false
}
function apply(value: GlobalSettings) {
  state.value = value
  draft.value = { ...value.stored }
}
async function save() {
  await run(async () => {
    apply(await saveGlobalSettings(draft.value))
    const auth = useAuthStore()
    if (auth.user && state.value) {
      auth.setUser({
        ...auth.user,
        navigation: {
          ...auth.user.navigation,
          infrastructure:
            state.value.effective.central_legal_text_management &&
            auth.user.global_infrastructure_capabilities.edit,
        },
      })
    }
  }, t('global_settings.saved'))
}
onMounted(async () => {
  await run(async () => {
    apply(await getGlobalSettings())
  }, '')
  loading.value = false
})
</script>
<template>
  <BorderHeadingCard
    as="form"
    title="madLink Features"
    class="global-settings-form"
    @submit.prevent="save"
  >
    <MadlinkMatrixTable
      :action-label="t('global_settings.setting')"
      :columns="columns"
      :rows="rows"
      :disabled="disabled"
    >
      <template #label="{ row }">
        <span class="feature-label"
          >{{ row.label }}
          <button
            v-if="row.key === 'central_legal_text_management'"
            ref="helpTrigger"
            type="button"
            class="feature-help"
            :disabled="impactLoading"
            :aria-label="t('global_settings.legal_help_title')"
            @click="helpOpen = true"
          >
            <PhQuestion
              :size="20"
              aria-hidden="true"
            />
          </button>
          <UtmConsentHelpDialog v-else-if="row.key === 'strict_eu_compliance_mode'">
            <button
              type="button"
              class="feature-help"
              :aria-label="t('utm_consent_help.title')"
            >
              <PhQuestion
                :size="20"
                aria-hidden="true"
              />
            </button>
          </UtmConsentHelpDialog>
        </span>
      </template>
      <template #cell="{ row }">
        <DisabledReasonTooltip
          :reason="['forgot_password_feature', 'email_invites_feature'].includes(row.key) ? reason : null"
        >
          <CheckboxRoot
            :ref="row.key === 'central_legal_text_management' ? setImpactTrigger : undefined"
            :id="row.key"
            class="global-checkbox"
            :model-value="draft[row.key as FeatureKey]"
            :disabled="rowDisabled(row.key)"
            :aria-label="row.label"
            @update:model-value="setDraft(row.key, $event)"
          >
            <CheckboxIndicator><PhCheck :size="16" /></CheckboxIndicator>
          </CheckboxRoot>
        </DisabledReasonTooltip>
      </template>
    </MadlinkMatrixTable>
    <button
      class="btn btn-primary"
      type="submit"
      :disabled="disabled || !dirty"
    >
      {{ t('common.save') }}
    </button>
  </BorderHeadingCard>

  <LegalManagementDialogs
    v-model:help-open="helpOpen"
    v-model:impact-open="impactOpen"
    :pages="impactPages"
    :help-trigger="helpTrigger"
    :impact-trigger="impactTrigger"
    @confirm="confirmDisable"
  />

  <GlobalMediaLimitsForm
    :limits="state?.limits ?? null"
    :loading="loading"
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
.feature-label {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}
.feature-help {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 4px;
  border: 0;
  border-radius: var(--radius-sm);
  background: transparent;
  color: var(--muted-foreground);
  cursor: pointer;
}
.feature-help:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 2px;
}
.global-settings-form {
  display: grid;
  gap: 20px;
}
.global-settings-form > button {
  justify-self: end;
}
.global-checkbox {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 22px;
  height: 22px;
  border: 1px solid var(--border);
  border-radius: 4px;
  background: var(--background);
  color: var(--primary-foreground);
}
.global-checkbox[data-state='checked'] {
  background: var(--primary);
  border-color: var(--primary);
}
.global-checkbox:disabled {
  opacity: 0.55;
}
</style>
