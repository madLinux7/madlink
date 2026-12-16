<script setup lang="ts">
import { PhKey } from '@phosphor-icons/vue'
import { PhCaretDown } from '@phosphor-icons/vue'
import { getFeatures } from '@/api/globalSettings'
import { computed, ref, onMounted, useTemplateRef, type VNode } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import { Passkeys, UserCancelledError } from '@laravel/passkeys'
import { isAxiosError } from 'axios'
import {
  AccordionContent,
  AccordionHeader,
  AccordionItem,
  AccordionRoot,
  AccordionTrigger,
} from 'reka-ui'

import AppearanceMenu from '@/components/ui/AppearanceMenu.vue'
import DashboardBrand from '@/components/ui/DashboardBrand.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
import InstanceLegalLinks from '@/components/legal/InstanceLegalLinks.vue'
import MadlinkPinInput from '@/components/ui/MadlinkPinInput.vue'

const { t } = useI18n()
const router = useRouter()
const auth = useAuthStore()

const resetEnabled = ref(false)
onMounted(async () => {
  try {
    resetEnabled.value = (await getFeatures()).forgot_password_feature
  } catch {
    resetEnabled.value = false
  }
})
const email = ref('')
const password = ref('')
const requiresTwoFactor = ref(false)
const twoFactorCode = ref('')
const recoveryOpen = ref(false)
const recoveryCode = ref('')
const pinInput = useTemplateRef('pinInput')
const errorToastOpen = ref(false)
const errorMessage = ref('')
const challengeExpired = 'Authentication challenge expired.'
// The backend marks its refusals only by their text; all of them are 422.
const refusalKeys: Record<string, string> = {
  'Invalid credentials.': 'auth.error.invalid_credentials',
  'The authentication code is invalid.': 'auth.error.invalid_code',
  [challengeExpired]: 'auth.error.challenge_expired',
}
const activeCode = computed(() => (recoveryOpen.value ? recoveryCode.value : twoFactorCode.value))
const codeComplete = computed(() =>
  recoveryOpen.value ? recoveryCode.value.length > 0 : twoFactorCode.value.length === 6,
)
const passkeysSupported = Passkeys.isSupported()

async function handleSubmit() {
  try {
    const challengeRequired = await auth.login(email.value, password.value)
    requiresTwoFactor.value = challengeRequired
    if (!challengeRequired) await router.push({ name: 'dashboard-root' })
  } catch (error: unknown) {
    showError(error)
  }
}

/** Every failed sign-in step is told by a translated toast, never by the backend's English text. */
function showError(error: unknown, fallbackKey = 'auth.error.failed') {
  const response = isAxiosError(error) ? error.response : undefined
  const key =
    response?.status === 429
      ? 'auth.error.throttled'
      : response?.status === 422
        ? refusalKeys[String(response.data?.message)]
        : undefined
  errorMessage.value = t(key ?? fallbackKey)
  errorToastOpen.value = true
  // The backend has dropped the challenge, so only a new sign-in helps.
  if (response?.data?.message === challengeExpired) {
    requiresTwoFactor.value = false
    toggleRecovery(false)
  }
}

function focusRecoveryField(vnode: VNode) {
  // No scrolling: the area is still collapsed when the field mounts.
  ;(vnode.el as HTMLInputElement).focus({ preventScroll: true })
}

function toggleRecovery(open: boolean) {
  recoveryOpen.value = open
  if (!open) recoveryCode.value = ''
}

async function handleTwoFactor() {
  if (!codeComplete.value) return
  try {
    await auth.completeTwoFactor(activeCode.value)
    await router.push({ name: 'dashboard-root' })
  } catch (error: unknown) {
    showError(error)
    twoFactorCode.value = ''
    if (!recoveryOpen.value) pinInput.value?.focus()
  }
}

async function handlePasskey() {
  try {
    await auth.loginWithPasskey()
    await router.push({ name: 'dashboard-root' })
  } catch (error: unknown) {
    // The library rethrows the browser's NotAllowedError as its own error.
    const cancelled = error instanceof UserCancelledError
    showError(error, cancelled ? 'security.passkey_operation_cancelled' : 'auth.error.passkey')
  }
}
</script>

<template>
  <div class="login-page">
    <div class="auth-appearance">
      <AppearanceMenu />
    </div>
    <div class="login-column">
      <form
        v-if="!requiresTwoFactor"
        class="login-card card"
        @submit.prevent="handleSubmit"
      >
        <div class="login-header">
          <DashboardBrand variant="lockup" />
          <div class="login-heading">
            <h1 class="login-title">{{ t('auth.login_title') }}</h1>
          </div>
        </div>

        <button
          v-if="passkeysSupported"
          type="button"
          class="btn btn-primary login-action login-passkey"
          :disabled="auth.loading"
          @click="handlePasskey"
        >
          <PhKey
            :size="24"
            aria-hidden="true"
          />
          {{ auth.loading ? t('common.loading') : t('auth.passkey') }}
        </button>

        <div
          v-if="passkeysSupported"
          class="login-divider"
          aria-hidden="true"
        >
          <span>{{ t('auth.alternative') }}</span>
        </div>

        <div class="login-credentials">
          <div class="form-field">
            <label
              class="madlink-dense-label"
              for="email"
              >{{ t('auth.email') }}</label
            >
            <input
              id="email"
              v-model="email"
              type="email"
              required
              autocomplete="email webauthn"
              :placeholder="t('auth.email')"
            />
          </div>

          <div class="form-field">
            <label
              class="madlink-dense-label"
              for="password"
              >{{ t('auth.password') }}</label
            >
            <input
              id="password"
              v-model="password"
              type="password"
              required
              autocomplete="current-password"
              :placeholder="t('auth.password')"
            />

            <RouterLink
              v-if="resetEnabled"
              to="/forgot-password"
              style="margin-top: 8px"
            >
              {{ t('recovery.forgot') }}
            </RouterLink>
          </div>


          <button
            type="submit"
            class="btn btn-secondary login-action"
            :disabled="auth.loading"
          >
            {{ auth.loading ? t('common.loading') : t('auth.submit') }}
          </button>
        </div>
      </form>

      <form
        v-else
        class="login-card card"
        @submit.prevent="handleTwoFactor"
      >
        <div class="login-header">
          <DashboardBrand variant="lockup" />

          <div class="login-heading">
            <h1 class="login-title">{{ t('auth.two_factor_title') }}</h1>
            <p class="login-subtitle">{{ t('auth.two_factor_help') }}</p>
          </div>
        </div>
        <MadlinkPinInput
          ref="pinInput"
          v-model="twoFactorCode"
          :label="t('auth.authentication_code')"
          :readonly="auth.loading"
          autofocus
        />
        <AccordionRoot
          type="single"
          collapsible
          @update:model-value="toggleRecovery($event === 'recovery')"
        >
          <AccordionItem value="recovery">
            <AccordionHeader
              as="h2"
              class="recovery-heading"
            >
              <AccordionTrigger class="recovery-trigger">
                <span>{{ t('auth.use_recovery_code') }}</span>
                <PhCaretDown
                  :size="16"
                  aria-hidden="true"
                />
              </AccordionTrigger>
            </AccordionHeader>
            <Transition name="collapse">
              <AccordionContent class="recovery-content">
                <div class="form-field recovery-field">
                  <label
                    class="madlink-dense-label"
                    for="recovery-code"
                    >{{ t('auth.recovery_code') }}</label
                  >
                  <input
                    id="recovery-code"
                    v-model.trim="recoveryCode"
                    type="text"
                    autocomplete="off"
                    autocapitalize="none"
                    spellcheck="false"
                    @vue:mounted="focusRecoveryField"
                  />
                </div>
              </AccordionContent>
            </Transition>
          </AccordionItem>
        </AccordionRoot>
        <button
          type="submit"
          class="btn btn-primary login-action"
          :disabled="auth.loading || !codeComplete"
        >
          {{ auth.loading ? t('common.loading') : t('auth.continue') }}
        </button>
      </form>
      <InstanceLegalLinks />
    </div>
  </div>
  <ErrorToast
    v-model:open="errorToastOpen"
    :msg="errorMessage"
  />
</template>

<style scoped>
.login-page {
  min-height: 100vh;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 24px;
  background: var(--background);
}

.auth-appearance {
  position: fixed;
  top: 18px;
  right: 18px;
}

.login-column {
  position: relative;
  width: 100%;
  max-width: 400px;
}

.login-card {
  width: 100%;
  display: flex;
  flex-direction: column;
  gap: 18px;
  padding: 36px 32px 32px;
}

.login-header {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 16px;
}

.login-heading {
  display: flex;
  flex-direction: column;
  gap: 4px;
  text-align: center;
}

.login-title {
  font-size: 20px;
  font-weight: 700;
  line-height: 1.25;
  color: var(--foreground);
  word-break: normal;
}

.login-subtitle {
  max-width: 280px;
  color: var(--muted-foreground);
  font-size: 14px;
  line-height: 1.4;
}

.login-action {
  width: 100%;
  justify-content: center;
  min-height: 40px;
}

.login-divider {
  display: flex;
  align-items: center;
  gap: 12px;
  color: var(--muted-foreground);
  font-size: 12px;
}

.login-divider::before,
.login-divider::after {
  content: '';
  height: 1px;
  flex: 1;
  background: var(--border);
}

.login-credentials {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.recovery-heading {
  margin: 0;
  font: inherit;
}

.recovery-trigger {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  width: 100%;
  padding: 0;
  color: var(--muted-foreground);
  background: transparent;
  border: 0;
  font: inherit;
  font-size: 14px;
  text-align: left;
  cursor: pointer;
}

.recovery-trigger svg {
  flex-shrink: 0;
  transition: transform var(--transition);
}

.recovery-trigger[data-state='open'] svg {
  transform: rotate(180deg);
}

/* The negative margin gives the field's focus ring room inside the clipped area. */
.recovery-content {
  margin: 0 -4px -4px;
  overflow: hidden;
}

.recovery-field {
  padding: 12px 4px 4px;
}

.recovery-content[data-state='open'] {
  animation: recovery-open 160ms ease-out;
}

.recovery-content[data-state='closed'] {
  animation: recovery-close 160ms ease-out;
}

@keyframes recovery-open {
  from {
    height: 0;
    opacity: 0;
  }
  to {
    height: var(--reka-accordion-content-height);
    opacity: 1;
  }
}

@keyframes recovery-close {
  from {
    height: var(--reka-accordion-content-height);
    opacity: 1;
  }
  to {
    height: 0;
    opacity: 0;
  }
}

@media (max-width: 480px) {
  .login-page {
    padding: 12px;
  }

  .login-card {
    padding: 28px 20px 24px;
  }
}
</style>
