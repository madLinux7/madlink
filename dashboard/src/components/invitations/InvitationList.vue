<script setup lang="ts">
import InvitationItem from './InvitationItem.vue'
import type { AccountRecord } from '@/api/accounts'
import type { Page } from '@/types'
import { useI18n } from 'vue-i18n'
import type { Invitation } from '@/api/invitations'
defineProps<{
  items: Invitation[]
  busy: boolean
  mailEnabled: boolean
  pages: Page[]
  accounts: AccountRecord[]
}>()
const emit = defineEmits<{ resend: [id: string]; revoke: [item: Invitation] }>()
const { t } = useI18n()
</script>
<template>
  <div class="invitation-list">
    <p
      v-if="!items.length"
      class="section-desc"
    >
      {{ t('invitations.empty') }}
    </p>
    <InvitationItem
      v-for="item in items"
      :key="item.id"
      :item="item"
      :busy="busy"
      :mail-enabled="mailEnabled"
      :pages="pages"
      :accounts="accounts"
      @resend="emit('resend', $event)"
      @revoke="emit('revoke', $event)"
    />
  </div>
</template>
<style scoped>
.invitation-list {
  display: grid;
  gap: 14px;
  min-width: 0;
}
.invitation-item {
  display: grid;
  gap: 12px;
  border-top: 1px solid var(--border);
  padding-top: 14px;
  overflow-wrap: anywhere;
}
.invitation-item:first-child {
  border-top: 0;
  padding-top: 0;
}
.invitation-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
