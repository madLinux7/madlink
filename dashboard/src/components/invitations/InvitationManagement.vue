<script setup lang="ts">
import { PhCaretDown } from '@phosphor-icons/vue'
import { onMounted, ref } from 'vue'

import {
  AccordionContent,
  AccordionHeader,
  AccordionItem,
  AccordionRoot,
  AccordionTrigger,
} from 'reka-ui'
import { useI18n } from 'vue-i18n'
import { getFeatures } from '@/api/globalSettings'
import { useAuthStore } from '@/stores/auth'
import { useActionFeedback } from '@/composables/useActionFeedback'
import * as api from '@/api/invitations'
import { getAccounts, type AccountRecord } from '@/api/accounts'
import { getAllPages } from '@/api/page'
import type { Page } from '@/types'
import InvitationForm from './InvitationForm.vue'
import InvitationList from './InvitationList.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import SuccessToast from '@/components/ui/SuccessToast.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
const props = withDefaults(
  defineProps<{
    showForm?: boolean
    showList?: boolean
    standaloneForm?: boolean
    ownOnly?: boolean
  }>(),
  {
    showForm: true,
    showList: true,
    standaloneForm: false,
    ownOnly: false,
  },
)
const emit = defineEmits<{ changed: []; created: [] }>()
const { t } = useI18n()
const auth = useAuthStore()
const emailInvitesEnabled = ref(false)
const items = ref<api.Invitation[]>([])
const pages = ref<Page[]>([])
const accounts = ref<AccountRecord[]>([])
const pending = ref<api.Invitation | null>(null)
const { busy, successMessage, errorMessage, successToastOpen, errorToastOpen, run } =
  useActionFeedback()
async function load() {
  emailInvitesEnabled.value = (await getFeatures()).email_invites_feature
  const [invitations, available, owners] = await Promise.all([
    api.listInvitations(),
    getAllPages(),
    auth.user?.role === 'superadmin' ? getAccounts() : Promise.resolve([]),
  ])
  items.value = props.ownOnly
    ? invitations.filter((item) => item.account_owner_id === auth.user?.id)
    : invitations
  pages.value = available
  accounts.value = owners
}
async function create(payload: api.InvitationPayload) {
  const created = await run(async () => {
    await api.createInvitation(payload)
  }, '')
  if (created) emit('created')
}
async function resend(id: string) {
  await run(async () => {
    await api.resendInvitation(id)
    await load()
    emit('changed')
  }, t('invitations.sent'))
}
async function revoke() {
  const item = pending.value
  if (!item) return
  pending.value = null
  await run(async () => {
    await api.revokeInvitation(item.id)
    await load()
    emit('changed')
  }, t('invitations.revoked'))
}
onMounted(() => run(load, ''))
</script>
<template>
  <section
    class="card invitation-management"
    :class="{ 'card--border-heading': showList }"
  >
    <Transition name="collapse">
      <h2
        v-if="showList"
        class="section-title card-border-heading"
      >
        {{ t('invitations.title') }}
      </h2>
    </Transition>
    <p
      v-if="!emailInvitesEnabled"
      class="section-desc"
    >
      {{ t('global_settings.invites_unavailable') }}
    </p>
    <Transition name="collapse">
      <AccordionRoot
        v-if="showForm && !standaloneForm"
        type="single"
        collapsible
      >
        <AccordionItem value="invite">
          <AccordionHeader class="invitation-heading">
            <AccordionTrigger class="invitation-trigger">
              <span>{{ t('invitations.create') }}</span>
              <PhCaretDown
                :size="18"
                aria-hidden="true"
              />
            </AccordionTrigger>
          </AccordionHeader>
          <Transition name="collapse">
            <AccordionContent class="invitation-content">
              <InvitationForm
                :accounts="accounts"
                :pages="pages"
                :owner-id="auth.user?.id ?? ''"
                :superadmin="auth.user?.role === 'superadmin'"
                :busy="busy || !emailInvitesEnabled"
                @submit="create"
              />
            </AccordionContent>
          </Transition>
        </AccordionItem>
      </AccordionRoot>
    </Transition>
    <InvitationForm
      v-if="showForm && standaloneForm"
      :accounts="accounts"
      :pages="pages"
      :owner-id="auth.user?.id ?? ''"
      :superadmin="auth.user?.role === 'superadmin'"
      :busy="busy || !emailInvitesEnabled"
      @submit="create"
    />
    <InvitationList
      v-if="showList"
      :pages="pages"
      :accounts="accounts"
      :items="items"
      :mail-enabled="emailInvitesEnabled"
      :busy="busy"
      @resend="resend"
      @revoke="pending = $event"
    />
    <ConfirmDialog
      :open="pending !== null"
      :title="t('invitations.revoke')"
      :description="t('invitations.revoke_help', { email: pending?.email })"
      :confirm-text="t('invitations.revoke')"
      :loading="busy"
      danger
      @update:open="
        (open) => {
          if (!open) pending = null
        }
      "
      @confirm="revoke"
    />
    <SuccessToast
      v-model:open="successToastOpen"
      :msg="successMessage"
    /><ErrorToast
      v-model:open="errorToastOpen"
      :msg="errorMessage"
    />
  </section>
</template>
<style scoped>
.invitation-management {
  display: grid;
  gap: 16px;
  min-width: 0;
  padding: 16px;
}
.invitation-heading {
  margin: 0;
  font: inherit;
}
.invitation-trigger {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  width: 100%;
  padding: 4px 0;
  border: 0;
  background: transparent;
  color: var(--foreground);
  font: inherit;
  font-weight: 600;
  text-align: left;
  cursor: pointer;
}
.invitation-trigger:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 4px;
}
.invitation-trigger svg {
  flex-shrink: 0;
  transition: transform var(--transition);
}
.invitation-trigger[data-state='open'] svg {
  transform: rotate(180deg);
}
.invitation-content {
  overflow: hidden;
}
.invitation-content :deep(.invitation-form) {
  padding-top: 16px;
}
.invitation-content[data-state='open'] {
  animation: invitation-open 160ms ease-out;
}
.invitation-content[data-state='closed'] {
  animation: invitation-close 160ms ease-out;
}
@keyframes invitation-open {
  from {
    height: 0;
    opacity: 0;
  }
  to {
    height: var(--reka-accordion-content-height);
    opacity: 1;
  }
}
@keyframes invitation-close {
  from {
    height: var(--reka-accordion-content-height);
    opacity: 1;
  }
  to {
    height: 0;
    opacity: 0;
  }
}
</style>
