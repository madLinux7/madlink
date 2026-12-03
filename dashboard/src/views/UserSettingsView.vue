<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import { PhUser } from '@phosphor-icons/vue'
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { PhFloppyDisk } from '@phosphor-icons/vue'
import { useAuthStore } from '@/stores/auth'
import * as securityApi from '@/api/security'
import PageHeading from '@/components/ui/PageHeading.vue'
import SecurityEnrollment from '@/components/setup/SecurityEnrollment.vue'
import { useActionFeedback } from '@/composables/useActionFeedback'
import ErrorToast from '@/components/ui/ErrorToast.vue'
import SuccessToast from '@/components/ui/SuccessToast.vue'

const auth = useAuthStore()
const { t } = useI18n()
const loading = ref(true)
const { busy, successMessage, errorMessage, successToastOpen, errorToastOpen, run } =
  useActionFeedback()
const name = ref('')
const email = ref('')
const newPassword = ref('')
const passwordConfirmation = ref('')
async function load() {
  loading.value = true
  const state = await securityApi.getSecurity()
  auth.setUser(state.user)
  name.value = state.user.name
  email.value = state.user.email
  loading.value = false
}

async function saveIdentity() {
  await run(async () => {
    const user = await securityApi.updateIdentity(name.value, email.value)
    auth.setUser(user)
  }, t('security.identity_updated'))
}

async function savePassword() {
  await run(async () => {
    await securityApi.updatePassword(newPassword.value, passwordConfirmation.value)
    newPassword.value = ''
    passwordConfirmation.value = ''
    await load()
  }, t('security.password_updated'))
}

onMounted(load)
</script>

<template>
  <div class="settings-content v-stack">
    <PageHeading
      class="settings-page-heading"
      :icon="PhUser"
      :eyebrow="t('page_heading.settings')"
      :title="t('page_heading.user_title')"
      :description="t('page_heading.user_desc')"
    />

    <div
      v-if="loading"
      class="settings-loading"
    >
      {{ t('security.loading') }}
    </div>
    <div
      v-else
      class="settings-stack"
    >
      <div class="primary-settings-grid">
        <BorderHeadingCard
          as="section"
          :title="t('security.identity')"
          :description="t('security.identity_help')"
          grouped
          class="settings-section"
        >
          <div class="form-field">
            <label
              class="madlink-dense-label"
              for="settings-name"
              >{{ t('security.name') }}</label
            >
            <input
              id="settings-name"
              v-model="name"
              type="text"
              autocomplete="name"
            />
          </div>
          <div class="form-field">
            <label
              class="madlink-dense-label"
              for="settings-email"
              >Email</label
            >
            <input
              id="settings-email"
              v-model="email"
              type="email"
              autocomplete="email"
            />
          </div>
          <button
            class="btn btn-primary"
            :disabled="busy"
            @click="saveIdentity"
          >
            <PhFloppyDisk
              :size="16"
              aria-hidden="true"
            />
            {{ t('security.save_identity') }}
          </button>
        </BorderHeadingCard>

        <BorderHeadingCard
          as="section"
          :title="t('security.password')"
          :description="t('security.password_help')"
          grouped
          class="settings-section"
        >
          <div class="form-field">
            <label
              class="madlink-dense-label"
              for="settings-password"
              >{{ t('security.new_password') }}</label
            >
            <input
              id="settings-password"
              v-model="newPassword"
              type="password"
              autocomplete="new-password"
            />
          </div>
          <div class="form-field">
            <label
              class="madlink-dense-label"
              for="settings-password-confirmation"
              >{{ t('security.confirm_new_password') }}</label
            >
            <input
              id="settings-password-confirmation"
              v-model="passwordConfirmation"
              type="password"
              autocomplete="new-password"
            />
          </div>
          <button
            class="btn btn-primary"
            :disabled="busy"
            @click="savePassword"
          >
            <PhFloppyDisk
              :size="16"
              aria-hidden="true"
            />
            {{ t('security.change_password') }}
          </button>
        </BorderHeadingCard>
      </div>

      <SecurityEnrollment border-heading />
      <SuccessToast
        v-model:open="successToastOpen"
        :msg="successMessage"
      /><ErrorToast
        v-model:open="errorToastOpen"
        :msg="errorMessage"
      />
    </div>
  </div>
</template>

<style scoped>
.settings-content {
  min-width: 0;
}
.settings-page-heading {
  width: 100%;
  max-width: 980px;
  margin-inline: auto;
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
.primary-settings-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
}

.settings-section {
  display: grid;
  align-content: start;
  gap: 12px;
}

.settings-section .btn {
  width: fit-content;
  justify-self: end;
}
:deep(.security-enrollment .btn-primary:not(.btn-icon)) {
  width: fit-content;
  margin-inline-start: auto;
  justify-self: end;
}
.button-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}
.button-row input {
  flex: 1 1 260px;
  width: auto;
  max-width: 420px;
}

.totp-enrollment {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 18px;
}
.totp-details {
  display: grid;
  gap: 12px;
}
.totp-qr {
  width: min-content;
  padding: 8px;
  background: #fff;
  overflow: hidden;
  border-radius: 8px;
}
.totp-qr :deep(svg) {
  width: 192px;
  height: 192px;
  display: block;
}

.recovery-codes {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px;
  padding: 16px;
  border: 1px dashed var(--primary);
  border-radius: var(--radius-sm);
}

.recovery-codes__header {
  display: flex;
  grid-column: 1 / -1;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}
.passkey-list {
  display: grid;
  gap: 8px;
}
.passkey-row {
  display: flex;
  grid-gap: 8px;
  margin-bottom: 4px;
}
.passkey-dialog {
  max-width: 420px;
}
.passkey-dialog__header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 16px;
  margin-bottom: 20px;
}
.passkey-dialog__title {
  font-size: 18px;
  font-weight: 600;
}
.passkey-dialog__desc {
  margin-top: 6px;
  color: var(--muted-foreground);
  font-size: 14px;
  line-height: 1.5;
}
.passkey-name-row {
  display: grid;
  gap: 6px;
}
.passkey-name-input {
  display: flex;
  align-items: center;
  gap: 8px;
}
.passkey-name-input input {
  min-width: 0;
  flex: 1;
}

@media (max-width: 860px) {
  .primary-settings-grid {
    grid-template-columns: 1fr;
  }
}
@media (max-width: 720px) {
  .passkey-row {
    grid-template-columns: 1fr 1fr;
  }
}
</style>
