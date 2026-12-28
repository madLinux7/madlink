<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { PhTrash } from '@phosphor-icons/vue'
import { SquarePen } from '@lucide/vue'
import type { ApiToken } from '@/api/tokens'
import { formatLocalDateTime } from '@/utils/formatDateTime'

defineProps<{
  tokens: ApiToken[]
  editingId: number | null
  revokingId: number | null
  busy: boolean
}>()
const emit = defineEmits<{ edit: [token: ApiToken]; revoke: [token: ApiToken] }>()
const { t } = useI18n()

const marked = ['delete_pages', 'manage_instance'] as const

function expiry(token: ApiToken): string {
  if (token.expires_at === null) return t('api_tokens.never_expires')
  const date = formatLocalDateTime(token.expires_at)
  return isExpired(token) ? t('api_tokens.expired', { date }) : t('api_tokens.expires', { date })
}
function isExpired(token: ApiToken): boolean {
  return token.expires_at !== null && new Date(token.expires_at) <= new Date()
}
function source(mirrored: boolean): string {
  return mirrored ? t('api_tokens.mirrored') : t('api_tokens.adjusted')
}
</script>

<template>
  <ul class="token-list">
    <li
      v-for="token in tokens"
      :key="token.id"
      class="token-item"
    >
      <div class="token-item__details">
        <strong>{{ token.name }}</strong>
        <p
          class="section-desc"
          :class="{ 'text-danger': isExpired(token) }"
        >
          {{ expiry(token) }}
        </p>
        <p class="section-desc">
          {{
            token.last_used_at
              ? t('api_tokens.last_used', { date: formatLocalDateTime(token.last_used_at) })
              : t('api_tokens.never_used')
          }}
        </p>
        <p class="section-desc">
          {{ t('accounts.global_permissions') }}: {{ source(token.mirrors_global_permissions) }} ·
          {{ t('api_tokens.page_permissions') }}: {{ source(token.mirrors_page_access) }}
        </p>
        <div
          v-if="marked.some((ability) => token.abilities.includes(ability))"
          class="token-item__marks"
        >
          <template
            v-for="ability in marked"
            :key="ability"
          >
            <span
              v-if="token.abilities.includes(ability)"
              class="token-item__mark"
              >{{ t(`api_tokens.marks.${ability}`) }}</span
            >
          </template>
        </div>
      </div>
      <div class="token-item__actions">
        <button
          class="btn btn-icon"
          type="button"
          :disabled="busy"
          :title="t('common.edit')"
          :aria-label="t('api_tokens.edit_named', { name: token.name })"
          aria-haspopup="dialog"
          :aria-expanded="editingId === token.id"
          :aria-controls="editingId === token.id ? 'api-token-dialog' : undefined"
          @click="emit('edit', token)"
        >
          <SquarePen
            :size="16"
            aria-hidden="true"
          />
        </button>
        <button
          class="btn btn-icon btn-danger-ghost"
          type="button"
          :disabled="busy"
          :title="t('api_tokens.revoke')"
          :aria-label="t('api_tokens.revoke_named', { name: token.name })"
          aria-haspopup="dialog"
          :aria-expanded="revokingId === token.id"
          :aria-controls="revokingId === token.id ? 'api-token-revoke-dialog' : undefined"
          @click="emit('revoke', token)"
        >
          <PhTrash
            :size="16"
            aria-hidden="true"
          />
        </button>
      </div>
    </li>
  </ul>
</template>

<style scoped>
.token-list {
  display: grid;
  gap: 14px;
  margin: 0;
  padding: 0;
  list-style: none;
}
.token-item {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
  min-width: 0;
}
.token-item + .token-item {
  padding-top: 14px;
  border-top: 1px solid var(--border);
}
.token-item__details {
  display: grid;
  gap: 4px;
  min-width: 0;
  overflow-wrap: anywhere;
}
.token-item__details .section-desc {
  margin: 0;
}
.token-item__marks {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 4px;
}
.token-item__mark {
  padding: 2px 8px;
  border: 1px solid currentColor;
  border-radius: 999px;
  color: var(--warning);
  font-size: 12px;
  font-weight: 600;
}
.token-item__actions {
  display: flex;
  flex-shrink: 0;
  gap: 4px;
}
</style>
