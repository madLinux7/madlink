<script setup lang="ts">
import { PhPower } from '@phosphor-icons/vue'
import { PhArrowCounterClockwise } from '@phosphor-icons/vue'
import { useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import PagePublishStateIndicator from '@/components/profile/PagePublishStateIndicator.vue'
import type { useSecurityEnrollment } from '@/composables/useSecurityEnrollment'
import { ShieldKeyhole } from '@lucide/vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import MadlinkPinInput from '@/components/ui/MadlinkPinInput.vue'
import RecoveryCodes from './RecoveryCodes.vue'
const props = defineProps<{
  state: ReturnType<typeof useSecurityEnrollment>['totp']
  borderHeading?: boolean
}>()
const { t } = useI18n()
const {
  totpEnabled,
  restricted,
  totpEnrollment,
  totpCode,
  recoveryCodes,
  busy,
  totpConfirmationAction,
  totpConfirmationTitle,
  totpConfirmationDescription,
  totpConfirmationButton,
  beginTotp,
  confirmTotp,
  copyRecoveryCodes,
  requestRegenerateCodes,
  requestDisableTotp,
  confirmTotpAction,
} = props.state
const pinInput = useTemplateRef('pinInput')

async function submitTotpCode() {
  if (totpCode.value.length < 6) return
  await confirmTotp()
  // The enrollment is still open, so the code was refused.
  if (totpEnrollment.value) {
    totpCode.value = ''
    pinInput.value?.focus()
  }
}
</script>
<template>
  <section
    class="card settings-section"
    :class="{ 'card--border-heading': borderHeading }"
  >
    <div>
      <h2
        class="section-title security-method-heading"
        :class="{ 'card-border-heading': borderHeading }"
      >
        <span>{{ t('security.authenticator_app') }} (2FA)</span>
        <span
          role="img"
          :aria-label="totpEnabled ? t('security.factor_enabled') : t('security.factor_disabled')"
          :title="totpEnabled ? t('security.factor_enabled') : t('security.factor_disabled')"
        >
          <PagePublishStateIndicator
            :published="totpEnabled"
            aria-hidden="true"
          />
        </span>
      </h2>
      <div class="section-desc">{{ t('security.authenticator_help') }}</div>
    </div>
    <Transition
      name="collapse"
      mode="out-in"
    >
      <form
        v-if="totpEnrollment"
        key="enrollment"
        class="totp-details"
        @submit.prevent="submitTotpCode"
      >
        <div class="totp-enrollment">
          <div
            class="totp-qr"
            v-html="totpEnrollment.qr_svg"
          />
          <code>{{ totpEnrollment.secret }}</code>
        </div>
        <MadlinkPinInput
          ref="pinInput"
          v-model="totpCode"
          :label="t('security.six_digit_code')"
          :readonly="busy"
          autofocus
        />
        <button
          type="submit"
          class="btn btn-primary"
          :disabled="busy || totpCode.length < 6"
        >
          {{ t('security.enable_authenticator') }}
        </button>
      </form>

      <div
        v-else-if="totpEnabled"
        key="enabled"
        class="button-row"
      >
        <button
          class="btn btn-secondary"
          :disabled="busy"
          v-if="!restricted"
          @click="requestRegenerateCodes"
        >
          <PhArrowCounterClockwise
            :size="16"
            aria-hidden="true"
          />
          {{ t('security.regenerate_recovery_codes') }}
        </button>
        <button
          class="btn btn-ghost text-danger"
          :disabled="busy"
          v-if="!restricted"
          @click="requestDisableTotp"
        >
          <PhPower
            :size="16"
            aria-hidden="true"
          />
          {{ t('security.disable_authenticator') }}
        </button>

        <small style="color: var(--muted-foreground)">
          {{ t('security.totp_enabled_help') }}
        </small>
      </div>

      <button
        v-else
        key="setup"
        class="btn btn-primary"
        :disabled="busy"
        @click="beginTotp"
      >
        <ShieldKeyhole
          :size="16"
          aria-hidden="true"
        />
        {{ t('security.setup_authenticator') }}
      </button>
    </Transition>

    <RecoveryCodes
      :recovery-codes="recoveryCodes"
      :busy="busy"
      @copy="copyRecoveryCodes"
    />
  </section>

  <ConfirmDialog
    :open="totpConfirmationAction !== null"
    :title="totpConfirmationTitle"
    :description="totpConfirmationDescription"
    :confirm-text="totpConfirmationButton"
    :loading="busy"
    danger
    @update:open="
      (open) => {
        if (!open) totpConfirmationAction = null
      }
    "
    @cancel="totpConfirmationAction = null"
    @confirm="confirmTotpAction"
  />
</template>
<style scoped>
.security-method-heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  margin: 0;
}
.security-method-heading > span:last-child {
  display: flex;
  flex-shrink: 0;
  padding: 6px;
}

.settings-section {
  padding: 16px;
  display: grid;
  align-content: start;
  gap: 14px;
  min-width: 0;
}
.button-row {
  display: flex;
  gap: 10px;
  flex-wrap: wrap;
}

.totp-details,
.totp-enrollment {
  display: grid;
  gap: 12px;
  min-width: 0;
}
.totp-enrollment code {
  overflow-wrap: anywhere;
}
.totp-qr {
  width: 192px;
  height: 192px;
  overflow: hidden;
  background: white;
}
.totp-qr :deep(svg) {
  width: 192px;
  height: 192px;
}
</style>
