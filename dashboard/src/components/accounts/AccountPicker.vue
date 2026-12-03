<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import MadlinkSelectField from '@/components/ui/MadlinkSelectField.vue'
const props = defineProps<{
  id: string
  accounts: { id: string; name: string; email: string; is_active: boolean }[]
  placeholder: string
  disabled?: boolean
  allowCreate?: boolean
}>()
const modelValue = defineModel<string>({ required: true })
const { t } = useI18n()
const options = computed(() => [
  ...(props.allowCreate
    ? [
        {
          value: '__new__',
          label: t('accounts.new_account'),
          description: '',
          status: '',
          statusActive: false,
        },
      ]
    : []),
  ...props.accounts.map((account) => ({
    value: account.id,
    label: account.name,
    description: account.email,
    status: account.is_active ? t('accounts.enabled') : t('accounts.disabled'),
    statusActive: account.is_active,
  })),
])
</script>
<template>
  <MadlinkSelectField
    :id="id"
    class="account-toolbar__select"
    :model-value="modelValue"
    :options="options"
    :placeholder="placeholder"
    :disabled="disabled"
    :aria-label="placeholder"
    @update:model-value="modelValue = $event"
  >
    <template #value="{ option }">
      <span
        v-if="option"
        class="account-choice"
      >
        <strong class="account-choice__name">{{ option.label }}</strong>
        <span class="account-choice__email">{{ option.description }}</span>
        <span
          v-if="option.status"
          class="account-choice__status"
          :class="{ 'account-choice__status--active': option.statusActive }"
        >
          {{ option.status }}
        </span>
      </span>
      <span v-else>{{ placeholder }}</span>
    </template>
    <template #option="{ option }">
      <span class="account-choice account-choice--option">
        <strong class="account-choice__name">{{ option.label }}</strong>
        <span class="account-choice__email">{{ option.description }}</span>
        <span
          v-if="option.status"
          class="account-choice__status"
          :class="{ 'account-choice__status--active': option.statusActive }"
        >
          {{ option.status }}
        </span>
      </span>
    </template>
  </MadlinkSelectField>
</template>
<style scoped>
:global(.account-choice) {
  display: grid;
  width: 100%;
  min-width: 0;
  grid-template-columns: minmax(0, 1fr) auto;
  column-gap: 16px;
  text-align: left;
}
:global(.account-choice__name),
:global(.account-choice__email) {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
:global(.account-choice__name) {
  font-size: 13px;
  font-weight: 650;
}
:global(.account-choice__email) {
  grid-column: 1;
  color: var(--muted-foreground);
  font-size: 11px;
}
:global(.account-choice__status) {
  display: inline-flex;
  grid-column: 2;
  grid-row: 1 / 3;
  align-items: center;
  gap: 6px;
  color: var(--muted-foreground);
  font-size: 11px;
  white-space: nowrap;
}
:global(.account-choice__status::before) {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: currentColor;
  content: '';
}
:global(.account-choice__status--active) {
  color: var(--success);
}
:global(.madlink-select-field__item:has(.account-choice--option)) {
  min-height: 54px;
  padding-inline: 12px 32px;
}
:global(.madlink-select-field__item:has(.account-choice--option) > span:first-child) {
  flex: 1;
  min-width: 0;
}
:global(.account-choice--option) {
  row-gap: 2px;
}

:deep(.madlink-select-field__trigger) {
  min-height: 48px;
  gap: 12px;
}
:deep(.madlink-select-field__trigger > span:first-child) {
  flex: 1;
  min-width: 0;
}
</style>
