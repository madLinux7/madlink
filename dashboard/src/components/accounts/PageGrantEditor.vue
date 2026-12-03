<script setup lang="ts">
import { PhCheck } from '@phosphor-icons/vue'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { CheckboxRoot, CheckboxIndicator, type CheckboxCheckedState } from 'reka-ui'

import type { PageAccessRecord } from '@/api/accounts'
import PermissionsTable from '@/components/ui/PermissionsTable.vue'
import MadlinkSelectField from '@/components/ui/MadlinkSelectField.vue'
const props = withDefaults(
  defineProps<{
    pages: { id: string; title: string; slug: string }[]
    disabled?: boolean
    idPrefix?: string
    readonly?: boolean
  }>(),
  { idPrefix: 'page-grant', readonly: false },
)
const grants = defineModel<PageAccessRecord[]>({ required: true })
const { t } = useI18n()
const selectedId = ref('')
const scopes = ['profile', 'design', 'links', 'support', 'analytics', 'media'] as const
type Scope = (typeof scopes)[number]
const columns = computed(() => [
  { key: 'read', label: t('accounts.permission_read') },
  { key: 'write', label: t('accounts.permission_write') },
])
const rows = computed(() => [
  ...scopes.map((key) => ({ key, label: t(`accounts.scopes.${key}`) })),
  { key: 'can_change_slug', label: t('accounts.change_slug') },
])
const options = computed(() =>
  props.pages.map((page) => ({ value: page.id, label: `${page.title} · /${page.slug}` })),
)
watch(
  () => props.pages,
  (pages) => {
    if (!pages.some((page) => page.id === selectedId.value)) selectedId.value = pages[0]?.id ?? ''
  },
  { immediate: true },
)
const access = computed(() => grants.value.find((grant) => grant.page_id === selectedId.value))
function checked(key: string, column: string): boolean {
  if (key === 'can_change_slug') return column === 'write' && Boolean(access.value?.can_change_slug)
  const level = access.value?.[key as Scope] ?? 'none'
  return column === 'read' ? level !== 'none' : level === 'write'
}
function update(key: string, column: string, value: CheckboxCheckedState): void {
  const grant: PageAccessRecord = {
    page_id: selectedId.value,
    profile: 'none',
    design: 'none',
    links: 'none',
    support: 'none',
    analytics: 'none',
    media: 'none',
    can_change_slug: false,
    ...access.value,
  }
  if (key === 'can_change_slug') grant.can_change_slug = value === true
  else {
    const scope = key as Scope
    if (scope === 'analytics') grant.analytics = value === true ? 'read' : 'none'
    else if (column === 'write') grant[scope] = value === true ? 'write' : 'read'
    else grant[scope] = value === true ? (grant[scope] === 'write' ? 'write' : 'read') : 'none'
  }
  grants.value = [...grants.value.filter((item) => item.page_id !== selectedId.value), grant]
}
</script>
<template>
  <div class="page-grants">
    <label
      :for="`${idPrefix}-page`"
      class="madlink-dense-label"
      >{{ t('accounts.page') }}</label
    >
    <MadlinkSelectField
      :id="`${idPrefix}-page`"
      v-model="selectedId"
      :options="options"
      :disabled="(disabled && !readonly) || pages.length === 0"
      :placeholder="t('accounts.no_pages')"
    />
    <Transition name="collapse">
      <div v-if="selectedId">
        <PermissionsTable
          :action-label="t('accounts.permission_rights')"
          :columns="columns"
          :rows="rows"
        >
          <template #cell="{ row, column }">
            <CheckboxRoot
              :id="`${idPrefix}-permission-${row.key}-${column.key}`"
              class="permission-checkbox"
              :model-value="checked(row.key, column.key)"
              :disabled="
                disabled ||
                (row.key === 'analytics' && column.key === 'write') ||
                (row.key === 'can_change_slug' && column.key === 'read')
              "
              :aria-label="`${row.label}: ${column.label}`"
              @update:model-value="update(row.key, column.key, $event)"
            >
              <CheckboxIndicator><PhCheck :size="14" /></CheckboxIndicator>
            </CheckboxRoot>
          </template>
        </PermissionsTable>
      </div>
      <p
        v-else
        class="section-desc"
      >
        {{ t('accounts.no_pages') }}
      </p>
    </Transition>
  </div>
</template>
<style scoped>
.page-grants {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
  min-width: 0;
}
.permission-checkbox {
  display: inline-flex;
  width: 22px;
  height: 22px;
  align-items: center;
  justify-content: center;
  border: 1px solid var(--ring);
  border-radius: 5px;
  background: var(--muted);
  color: var(--primary-foreground);
  cursor: pointer;
}
.permission-checkbox[data-state='checked'] {
  background: var(--primary);
  border-color: var(--primary);
}
.permission-checkbox:focus-visible {
  outline: 3px solid var(--ring);
  outline-offset: 2px;
}
.permission-checkbox:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}
</style>
