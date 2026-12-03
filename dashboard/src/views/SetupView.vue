<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import IdentityPasswordFields from '@/components/setup/IdentityPasswordFields.vue'
import SecurityEnrollment from '@/components/setup/SecurityEnrollment.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
import { useAuthStore } from '@/stores/auth'
import * as setupApi from '@/api/setup'
import AppearanceMenu from '@/components/ui/AppearanceMenu.vue'
import DashboardBrand from '@/components/ui/DashboardBrand.vue'

const { t } = useI18n()
const router = useRouter()
const auth = useAuthStore()

const name = ref('')
const email = ref('')
const password = ref('')
const passwordConfirmation = ref('')
const loading = ref(false)
const completed = ref(false)
const error = ref('')
const errorOpen = ref(false)

async function handleSubmit() {
  error.value = ''
  errorOpen.value = false
  loading.value = true
  try {
    const data = await setupApi.complete(
      name.value,
      email.value,
      password.value,
      passwordConfirmation.value,
    )
    auth.setUser(data.user)
    auth.needsSetup = false
    password.value = ''
    passwordConfirmation.value = ''
    completed.value = true
  } catch (err: unknown) {
    const e = err as { response?: { status?: number; data?: { message?: string } } }
    if (e.response?.status === 409) {
      error.value = t('setup.error.taken')
    } else {
      error.value = t('setup.error.generic')
    }
    errorOpen.value = true
  } finally {
    loading.value = false
  }
}

function finish() {
  void router.push({ name: 'dashboard-root' })
}
</script>

<template>
  <div class="setup-page">
    <div class="auth-appearance">
      <AppearanceMenu />
    </div>
    <Transition
      name="collapse"
      mode="out-in"
    >
      <section
        v-if="completed"
        key="security"
        class="setup-card setup-card--security card"
      >
        <DashboardBrand variant="lockup" />
        <h1 class="setup-title">{{ t('invitations.security_title') }}</h1>
        <p>{{ t('invitations.security_help') }}</p>
        <p class="section-desc">{{ t('setup.security_resume') }}</p>
        <SecurityEnrollment />
        <div>
          <button
            type="button"
            class="btn btn-primary"
            @click="finish"
          >
            {{ t('invitations.continue_to_account') }}
          </button>
        </div>
      </section>
      <form
        v-else
        key="account"
        class="setup-card card"
        @submit.prevent="handleSubmit"
      >
        <DashboardBrand variant="lockup" />

        <div class="setup-header">
          <h1 class="setup-title">{{ t('setup.title') }}</h1>
          <p class="setup-subtitle">{{ t('setup.subtitle') }}</p>
        </div>

        <IdentityPasswordFields
          v-model:name="name"
          v-model:password="password"
          v-model:password-confirmation="passwordConfirmation"
        />
        <div class="form-field">
          <label
            for="setup-email"
            class="madlink-dense-label"
            >{{ t('setup.email') }}</label
          ><input
            id="setup-email"
            v-model="email"
            type="email"
            required
            autocomplete="email"
          />
        </div>
        <button
          type="submit"
          class="btn btn-primary"
          style="width: 100%; justify-content: center"
          :disabled="loading"
        >
          {{ loading ? t('common.loading') : t('setup.submit') }}
        </button>
      </form>
    </Transition>
    <ErrorToast
      v-model:open="errorOpen"
      :msg="error"
    />
  </div>
</template>

<style scoped>
.setup-page {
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

.setup-card {
  width: 100%;
  max-width: 400px;
  display: flex;
  flex-direction: column;
  gap: 20px;
  padding: 32px;
  min-width: 0;
}

.setup-card--security {
  max-width: 800px;
  gap: 14px;
  padding: 24px;
}

.setup-header {
  text-align: center;
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.setup-title {
  font-size: 18px;
  font-weight: 700;
  color: var(--foreground);
}

.setup-subtitle {
  font-size: 14px;
  color: var(--muted-foreground);
}
</style>
