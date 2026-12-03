<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { formatLocalDateTime } from '@/utils/formatDateTime'
import PageGrantEditor from '@/components/accounts/PageGrantEditor.vue'
import type { Invitation } from '@/api/invitations'
import type { AccountRecord } from '@/api/accounts'
import type { Page } from '@/types'
const props = defineProps<{
  item: Invitation
  mailEnabled: boolean
  busy: boolean
  pages: Page[]
  accounts: AccountRecord[]
}>()
const emit = defineEmits<{ resend: [id: string]; revoke: [item: Invitation] }>()
const { t } = useI18n()
const expanded = ref(false)
const grants = computed({ get: () => props.item.page_access, set: () => {} })
const owner = computed(() =>
  props.accounts.find((account) => account.id === props.item.account_owner_id),
)
const pages = computed(() =>
  props.pages.filter((page) => props.item.page_access.some((grant) => grant.page_id === page.id)),
)
</script>
<template>
  <article class="invitation-item">
    <div>
      <strong>{{ item.email }}</strong>
      <p class="section-desc">
        {{ t(`accounts.roles.${item.role}`) }} · {{ t(`invitations.${item.status}`) }} ·
        {{ item.locale.toUpperCase() }}
      </p>
      <p
        v-if="owner"
        class="section-desc"
      >
        {{ t('accounts.account_owner') }}: {{ owner.name }} · {{ owner.email }}
      </p>
      <p class="section-desc">
        {{ t('invitations.expires') }}: {{ formatLocalDateTime(item.expires_at) }}
      </p>
    </div>
    <div class="invitation-actions">
      <button
        v-if="item.role === 'employee'"
        class="btn btn-secondary"
        :aria-expanded="expanded"
        @click="expanded = !expanded"
      >
        {{ t('common.permissions') }}</button
      ><button
        class="btn btn-secondary"
        :disabled="busy || !mailEnabled || item.status === 'accepted'"
        :title="!mailEnabled ? t('global_settings.invites_unavailable') : undefined"
        @click="emit('resend', item.id)"
      >
        {{ t('invitations.resend') }}</button
      ><button
        class="btn btn-danger"
        :disabled="busy || item.status === 'accepted' || item.status === 'revoked'"
        @click="emit('revoke', item)"
      >
        {{ t('invitations.revoke') }}
      </button>
    </div>
    <Transition name="collapse"
      ><PageGrantEditor
        v-if="expanded"
        v-model="grants"
        :pages="pages"
        disabled
        readonly
        :id-prefix="`invitation-${item.id}`"
    /></Transition>
  </article>
</template>
<style scoped>
.invitation-item {
  display: grid;
  gap: 12px;
  border-top: 1px solid var(--border);
  padding-top: 14px;
  overflow-wrap: anywhere;
  min-width: 0;
}
.invitation-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
