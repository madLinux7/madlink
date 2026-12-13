<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useActionFeedback } from '@/composables/useActionFeedback'
import * as api from '@/api/invitations'
import IdentityPasswordFields from '@/components/setup/IdentityPasswordFields.vue'
import SecurityEnrollment from '@/components/setup/SecurityEnrollment.vue'
import DashboardBrand from '@/components/ui/DashboardBrand.vue'
import AppearanceMenu from '@/components/ui/AppearanceMenu.vue'
import SuccessToast from '@/components/ui/SuccessToast.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
import InstanceLegalLinks from '@/components/legal/InstanceLegalLinks.vue'
const { t, locale } = useI18n()
const auth = useAuthStore()
const router = useRouter()
const token = ref(new URLSearchParams(window.location.search).get('token') ?? '')
const invitation = ref<api.Invitation | null>(null)
const invalid = ref(false)
const accepted = ref(false)
const name = ref('')
const password = ref('')
const confirmation = ref('')
const { busy, successMessage, errorMessage, successToastOpen, errorToastOpen, run } =
  useActionFeedback()
onMounted(async () => {
  if (!auth.initialized) await auth.initialize()
  if (!token.value) {
    invalid.value = true
    return
  }
  try {
    invitation.value = await api.inspectInvitation(token.value)
    locale.value = invitation.value.locale
  } catch {
    invalid.value = true
  }
})
async function accept() {
  await run(async () => {
    const user = await api.acceptInvitation(
      token.value,
      name.value,
      password.value,
      confirmation.value,
    )
    token.value = ''
    const acceptedUrl = new URL(window.location.href)
    acceptedUrl.searchParams.delete('token')
    window.history.replaceState(window.history.state, '', acceptedUrl.pathname + acceptedUrl.search)
    password.value = ''
    confirmation.value = ''
    auth.setUser(user)
    accepted.value = true
  }, t('invitations.accepted_message'))
}
async function logout() {
  await run(() => auth.logout(), t('invitations.logout'))
}
function finish() {
  void router.push({ name: 'dashboard-root' })
}
</script>
<template>
  <main class="invitation-page">
    <div class="appearance"><AppearanceMenu /></div>
    <div class="invitation-column">
      <div class="card invitation-card">
        <DashboardBrand variant="lockup" />
        <Transition
          name="collapse"
          mode="out-in"
        >
          <section
            v-if="accepted"
            key="security"
            class="invitation-step"
          >
            <h1>{{ t('invitations.security_title') }}</h1>
            <p>{{ t('invitations.security_help') }}</p>
            <p class="section-desc">{{ t('invitations.resume') }}</p>
            <SecurityEnrollment />
            <div class="finish-actions">
              <button
                class="btn btn-primary"
                @click="finish"
              >
                {{ t('invitations.continue_to_account') }}
              </button>
            </div>
          </section>
          <section
            v-else-if="invalid"
            key="invalid"
          >
            <p role="alert">{{ t('invitations.invalid') }}</p>
            <RouterLink to="/login">{{ t('invitations.resume') }}</RouterLink>
          </section>
          <section
            v-else-if="auth.authenticated"
            key="logout"
          >
            <p>{{ t('invitations.sign_out') }}</p>
            <button
              class="btn btn-primary"
              :disabled="busy"
              @click="logout"
            >
              {{ t('invitations.logout') }}
            </button>
          </section>
          <form
            v-else-if="invitation"
            key="accept"
            class="invitation-step"
            @submit.prevent="accept"
          >
            <h1>{{ t('invitations.accept') }}</h1>
            <p>{{ t(`accounts.roles.${invitation.role}`) }}</p>
            <label
              for="invited-email"
              class="madlink-dense-label"
              >{{ t('setup.email') }}</label
            ><input
              id="invited-email"
              :value="invitation.email"
              type="email"
              readonly
            />
            <IdentityPasswordFields
              prefix="invitation"
              v-model:name="name"
              v-model:password="password"
              v-model:password-confirmation="confirmation"
            />
            <button
              class="btn btn-primary"
              :disabled="busy"
            >
              {{ t('invitations.accept') }}
            </button>
          </form>
          <p
            v-else
            key="loading"
          >
            {{ t('common.loading') }}
          </p>
        </Transition>
      </div>
      <InstanceLegalLinks />
    </div>
    <SuccessToast
      v-model:open="successToastOpen"
      :msg="successMessage"
    /><ErrorToast
      v-model:open="errorToastOpen"
      :msg="errorMessage"
    />
  </main>
</template>
<style scoped>
.invitation-page {
  min-height: 100vh;
  padding: 72px 16px 24px;
  background: var(--background);
}
.appearance {
  position: fixed;
  top: 18px;
  right: 18px;
}
.invitation-column {
  position: relative;
  width: min(800px, 100%);
  margin: auto;
}
.invitation-card {
  padding: 24px;
  display: grid;
  gap: 20px;
  min-width: 0;
}
.invitation-step {
  display: grid;
  gap: 14px;
  min-width: 0;
}
.finish-actions {
  display: flex;
  gap: 12px;
  flex-wrap: wrap;
}
</style>
