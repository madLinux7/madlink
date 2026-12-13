<script setup lang="ts">
import { onMounted, shallowRef } from 'vue'
import { useAuthStore } from '@/stores/auth'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { getFeatures } from '@/api/globalSettings'
import { resetPassword, finishRecovery, recoveryEnrollmentApi } from '@/api/recovery'
import IdentityPasswordFields from '@/components/setup/IdentityPasswordFields.vue'
import SecurityEnrollment from '@/components/setup/SecurityEnrollment.vue'
import SuccessToast from '@/components/ui/SuccessToast.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
import { useActionFeedback } from '@/composables/useActionFeedback'
import InstanceLegalLinks from '@/components/legal/InstanceLegalLinks.vue'
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { t } = useI18n()
const token = shallowRef(typeof route.query.token === 'string' ? route.query.token : '')
const email = shallowRef(typeof route.query.email === 'string' ? route.query.email : '')
const name = shallowRef('')
const password = shallowRef('')
const confirmation = shallowRef('')
const enabled = shallowRef(false)
const enrollment = shallowRef(false)
const enrollmentBusy = shallowRef(false)
const { busy, run, successMessage, errorMessage, successToastOpen, errorToastOpen } =
  useActionFeedback()
onMounted(() =>
  run(async () => {
    enabled.value = (await getFeatures()).forgot_password_feature
    if (!token.value) {
      await recoveryEnrollmentApi.getSecurity()
      enrollment.value = true
    }
  }, ''),
)
async function submit() {
  await run(async () => {
    await resetPassword(email.value, token.value, password.value, confirmation.value)
    auth.user = null
    token.value = ''
    password.value = ''
    confirmation.value = ''
    await router.replace({ name: 'reset-password', query: {} })
    enrollment.value = true
  }, t('recovery.reset_done'))
}
async function finish() {
  await run(async () => {
    await finishRecovery()
    await router.replace({ name: 'login' })
  }, '')
}
</script>
<template>
  <main class="recovery-page">
    <div class="recovery-column">
      <div class="card recovery-card">
        <Transition
          name="collapse"
          mode="out-in"
        >
          <div
            v-if="enrollment"
            key="enrollment"
            class="recovery-step"
          >
            <h1>{{ t('recovery.security') }}</h1>
            <p>{{ t('recovery.security_help') }}</p>
            <SecurityEnrollment
              :api="recoveryEnrollmentApi"
              restricted
              @busy="enrollmentBusy = $event"
            />
            <button
              class="btn btn-primary"
              :disabled="busy || enrollmentBusy"
              @click="finish"
            >
              {{ t('recovery.finish') }}
            </button>
          </div>
          <form
            v-else
            key="password"
            class="recovery-step"
            @submit.prevent="submit"
          >
            <h1>{{ t('recovery.reset') }}</h1>
            <p>{{ t('recovery.factor_removal') }}</p>
            <p v-if="!enabled">{{ t('recovery.unavailable') }}</p>
            <fieldset :disabled="busy || !enabled || !token">
              <IdentityPasswordFields
                v-model:name="name"
                v-model:password="password"
                v-model:password-confirmation="confirmation"
                hide-name
                prefix="reset"
              />
            </fieldset>
            <button
              class="btn btn-primary"
              :disabled="busy || !enabled || !token"
            >
              {{ t('recovery.reset') }}
            </button>
            <RouterLink to="/login">{{ t('recovery.login') }}</RouterLink>
          </form>
        </Transition>
      </div>
      <InstanceLegalLinks />
    </div>
  </main>
  <SuccessToast
    v-model:open="successToastOpen"
    :msg="successMessage"
  /><ErrorToast
    v-model:open="errorToastOpen"
    :msg="errorMessage"
  />
</template>
<style scoped>
.recovery-page {
  min-height: 100vh;
  display: grid;
  place-items: center;
  padding: 24px;
}
.recovery-column {
  position: relative;
  width: 100%;
  max-width: 880px;
}
.recovery-card {
  padding: 24px;
}
.recovery-step {
  display: grid;
  gap: 18px;
}
fieldset {
  border: 0;
  padding: 0;
  margin: 0;
  display: grid;
  gap: 16px;
  min-width: 0;
}
</style>
