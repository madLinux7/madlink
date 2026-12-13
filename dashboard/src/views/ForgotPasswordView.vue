<script setup lang="ts">
import { onMounted, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { getFeatures } from '@/api/globalSettings'
import { forgotPassword } from '@/api/recovery'
import { useActionFeedback } from '@/composables/useActionFeedback'
import SuccessToast from '@/components/ui/SuccessToast.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
import InstanceLegalLinks from '@/components/legal/InstanceLegalLinks.vue'
const { t } = useI18n()
const email = shallowRef('')
const featureState = shallowRef<'loading' | 'enabled' | 'unavailable' | 'error'>('loading')
const { busy, run, successMessage, errorMessage, successToastOpen, errorToastOpen } =
  useActionFeedback()
async function loadFeatures() {
  if (busy.value) return
  featureState.value = 'loading'
  const loaded = await run(async () => {
    featureState.value = (await getFeatures()).forgot_password_feature ? 'enabled' : 'unavailable'
  }, '')
  if (!loaded) featureState.value = 'error'
}
onMounted(loadFeatures)
async function submit() {
  if (featureState.value !== 'enabled') return
  await run(() => forgotPassword(email.value), t('recovery.requested'))
}
</script>
<template>
  <main class="recovery-page">
    <div class="recovery-column">
      <section
        class="card recovery-card"
        aria-labelledby="recovery-title"
      >
        <h1 id="recovery-title">{{ t('recovery.forgot') }}</h1>

        <div
          class="recovery-content"
          aria-live="polite"
          :aria-busy="featureState === 'loading'"
        >
          <Transition
            name="collapse"
            mode="out-in"
          >
            <p v-if="featureState === 'loading'">{{ t('recovery.loading') }}</p>
            <div
              v-else-if="featureState === 'error'"
              class="recovery-step"
            >
              <p>{{ t('recovery.load_failed') }}</p>
              <button
                type="button"
                class="btn btn-secondary"
                @click="loadFeatures"
              >
                {{ t('recovery.retry') }}
              </button>
            </div>
            <div
              v-else-if="featureState === 'unavailable'"
              class="recovery-step"
            >
              <p>{{ t('recovery.unavailable') }}</p>
              <p>{{ t('recovery.unavailable_help') }}</p>
            </div>
            <form
              v-else
              class="recovery-step"
              :aria-busy="busy"
              @submit.prevent="submit"
            >
              <label for="recovery-email">{{ t('auth.email') }}</label>
              <input
                id="recovery-email"
                v-model="email"
                type="email"
                autocomplete="email"
                required
                :disabled="busy"
              />
              <button
                class="btn btn-primary"
                :disabled="busy"
              >
                {{ t(busy ? 'recovery.sending' : 'recovery.send') }}
              </button>
            </form>
          </Transition>
        </div>
        <RouterLink
          class="recovery-back"
          :to="{ name: 'login' }"
        >
          {{ t('recovery.back_to_sign_in') }}
        </RouterLink>
      </section>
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
.recovery-step {
  display: grid;
  gap: 16px;
}
.recovery-back {
  display: inline-flex;
  align-items: center;
  min-height: 44px;
  justify-self: start;
}
.recovery-column {
  position: relative;
  width: 100%;
  max-width: 520px;
}
.recovery-card {
  padding: 24px;
  display: grid;
  gap: 16px;
}
</style>
