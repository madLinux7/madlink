<script setup lang="ts">
import { PhKey } from '@phosphor-icons/vue'
import { getFeatures } from '@/api/globalSettings'
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import { Passkeys } from '@laravel/passkeys'

import AppearanceMenu from '@/components/ui/AppearanceMenu.vue'
import DashboardBrand from '@/components/ui/DashboardBrand.vue'
import InstanceLegalLinks from '@/components/legal/InstanceLegalLinks.vue'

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
const passkeysSupported = Passkeys.isSupported()

async function handleSubmit() {
  try {
    const challengeRequired = await auth.login(email.value, password.value)
    requiresTwoFactor.value = challengeRequired
    if (!challengeRequired) await router.push({ name: 'dashboard-root' })
  } catch {
    // error is set in the store
  }
}

async function handleTwoFactor() {
  try {
    await auth.completeTwoFactor(twoFactorCode.value)
    await router.push({ name: 'dashboard-root' })
  } catch {
    // error is set in the store
  }
}

async function handlePasskey() {
  try {
    await auth.loginWithPasskey()
    await router.push({ name: 'dashboard-root' })
  } catch (error: unknown) {
    auth.error = error instanceof Error ? error.message : t('auth.error.passkey')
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

          <div
            v-if="auth.error"
            class="form-error"
          >
            {{ auth.error }}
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
        <div class="form-field">
          <label
            class="madlink-dense-label"
            for="two-factor-code"
          >
            {{ t('auth.authentication_code') }}
          </label>
          <input
            id="two-factor-code"
            v-model="twoFactorCode"
            type="text"
            required
            autocomplete="one-time-code"
            autofocus
          />
        </div>
        <div
          v-if="auth.error"
          class="form-error"
        >
          {{ auth.error }}
        </div>
        <button
          type="submit"
          class="btn btn-primary login-action"
          :disabled="auth.loading"
        >
          {{ auth.loading ? t('common.loading') : t('auth.continue') }}
        </button>
      </form>
      <InstanceLegalLinks />
    </div>
  </div>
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

@media (max-width: 480px) {
  .login-page {
    padding: 12px;
  }

  .login-card {
    padding: 28px 20px 24px;
  }
}
</style>
