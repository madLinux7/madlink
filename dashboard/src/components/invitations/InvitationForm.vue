<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AccountRoleFields from '@/components/accounts/AccountRoleFields.vue'
import PageGrantEditor from '@/components/accounts/PageGrantEditor.vue'
import MadlinkSelectField from '@/components/ui/MadlinkSelectField.vue'
import type { AccountRecord, PageAccessRecord } from '@/api/accounts'
import type { InvitationPayload } from '@/api/invitations'
import type { Page } from '@/types'
const props = defineProps<{
  accounts: AccountRecord[]
  pages: Page[]
  ownerId: string
  superadmin: boolean
  busy: boolean
}>()
const emit = defineEmits<{ submit: [payload: InvitationPayload] }>()
const { t, locale } = useI18n()
const email = ref('')
const language = ref<'de' | 'en'>(locale.value === 'de' ? 'de' : 'en')
const role = ref<'owner' | 'employee'>(props.superadmin ? 'owner' : 'employee')
const owner = ref(props.ownerId)
const grants = ref<PageAccessRecord[]>([])
const available = computed(() => props.pages.filter((page) => page.owner_user_id === owner.value))
const languages = computed(() => [
  { value: 'de', label: 'Deutsch' },
  { value: 'en', label: 'English' },
])
watch([owner, role], () => {
  grants.value = []
})
const effective = computed(
  () =>
    role.value === 'owner' ||
    grants.value.some(
      (grant) =>
        grant.can_change_slug ||
        ['profile', 'design', 'links', 'support', 'analytics', 'media'].some(
          (scope) => grant[scope as keyof PageAccessRecord] !== 'none',
        ),
    ),
)
function submit() {
  emit('submit', {
    email: email.value,
    role: role.value,
    locale: language.value,
    page_access: role.value === 'employee' ? grants.value : [],
    ...(role.value === 'employee' ? { account_owner_id: owner.value } : {}),
  })
}
</script>
<template>
  <form
    class="invitation-form"
    @submit.prevent="submit"
  >
    <label
      for="invitation-email"
      class="madlink-dense-label"
      >{{ t('accounts.email') }}</label
    >
    <input
      id="invitation-email"
      v-model="email"
      type="email"
      autocomplete="email"
      required
      :disabled="busy"
    />
    <div
      class="invitation-options"
      :class="{ 'invitation-options--with-role': superadmin }"
    >
      <MadlinkSelectField
        id="invitation-language"
        v-model="language"
        :label="t('invitations.language')"
        :placeholder="t('invitations.language')"
        :options="languages"
        :disabled="busy"
      />
      <AccountRoleFields
        v-if="superadmin"
        v-model:role="role"
        v-model:account-owner-id="owner"
        :accounts="accounts"
      />
    </div>
    <Transition name="collapse"
      ><PageGrantEditor
        v-if="role === 'employee'"
        v-model="grants"
        :pages="available"
        :disabled="busy"
        id-prefix="invitation-create"
    /></Transition>
    <p class="section-desc">{{ t('invitations.rights_help') }}</p>
    <button
      class="btn btn-primary"
      :disabled="busy || !effective || (role === 'employee' && !owner)"
    >
      {{ t('invitations.send') }}
    </button>
  </form>
</template>
<style scoped>
.invitation-form {
  display: grid;
  gap: 12px;
  min-width: 0;
}
.invitation-options {
  display: grid;
  gap: 12px;
  min-width: 0;
}
.invitation-options :deep(.role-fields) {
  display: contents;
}
.invitation-options :deep(.role-fields > .madlink-select-field ~ .madlink-select-field) {
  grid-column: 1 / -1;
}
@media (min-width: 641px) {
  .invitation-options--with-role {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    align-items: start;
  }
}
.invitation-form > .btn {
  width: fit-content;
  justify-self: end;
}
</style>
