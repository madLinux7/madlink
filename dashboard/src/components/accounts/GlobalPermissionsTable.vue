<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { GlobalPermissions } from '@/api/accounts'
import DisabledReasonTooltip from '@/components/ui/DisabledReasonTooltip.vue'
import PermissionCheckbox from '@/components/ui/PermissionCheckbox.vue'
import PermissionsTable from '@/components/ui/PermissionsTable.vue'

const props = defineProps<{
  idPrefix: string
  /** Rights missing here cannot be ticked. */
  limit?: GlobalPermissions
  tooltipLayer?: number
}>()
/** Only the groups contained in the value get a row. */
const permissions = defineModel<GlobalPermissions>({ required: true })
const { t } = useI18n()

const columns = computed(() => [
  { key: 'edit', label: t('accounts.edit_permission') },
  { key: 'create', label: t('accounts.create_permission') },
  { key: 'delete', label: t('accounts.delete_permission') },
])
const rows = computed(() => [
  { key: 'legal', label: t('accounts.legal_permissions') },
  ...(permissions.value.infrastructure
    ? [{ key: 'infrastructure', label: t('infrastructure.permission_label') }]
    : []),
  ...(permissions.value.instance_wide_legals
    ? [
        {
          key: 'instance_wide_legals',
          label: t('accounts.instance_wide_legals_permissions'),
          disabled: !permissions.value.legal.edit,
          disabledReason: permissions.value.legal.edit
            ? null
            : t('accounts.instance_wide_legals_requires_legal_edit'),
        },
      ]
    : []),
  ...(permissions.value.themes
    ? [{ key: 'themes', label: t('accounts.theme_permissions') }]
    : []),
])

/** Undefined where the table has no checkbox. */
function value(from: GlobalPermissions, row: string, column: string): boolean | undefined {
  if (row === 'legal') return from.legal[column as keyof GlobalPermissions['legal']]
  if (row === 'themes')
    return column === 'create'
      ? from.themes?.install
      : column === 'delete'
        ? from.themes?.uninstall
        : undefined
  if (column !== 'edit') return undefined
  return row === 'infrastructure' ? from.infrastructure?.edit : from.instance_wide_legals?.edit
}

function isWithheld(row: string, column: string): boolean {
  return props.limit !== undefined && !value(props.limit, row, column)
}

function update(row: string, column: string, enabled: boolean): void {
  const next = { ...permissions.value }
  if (row === 'infrastructure') next.infrastructure = { edit: enabled }
  else if (row === 'instance_wide_legals') next.instance_wide_legals = { edit: enabled }
  else if (row === 'themes' && next.themes)
    next.themes = { ...next.themes, [column === 'create' ? 'install' : 'uninstall']: enabled }
  else if (row === 'legal') {
    // Deleting includes creating, creating includes editing.
    const order = ['edit', 'create', 'delete']
    const changed = order.indexOf(column)
    const legal = (key: 'edit' | 'create' | 'delete') => {
      const position = order.indexOf(key)
      if (position === changed) return enabled
      if (enabled) return position < changed || next.legal[key]
      return position < changed && next.legal[key]
    }
    next.legal = { edit: legal('edit'), create: legal('create'), delete: legal('delete') }
    if (!next.legal.edit && next.instance_wide_legals) next.instance_wide_legals = { edit: false }
  }
  permissions.value = next
}
</script>

<template>
  <PermissionsTable
    :action-label="t('accounts.permission_actions')"
    :columns="columns"
    :rows="rows"
  >
    <template #cell="{ row, column, disabled, disabledReason }">
      <DisabledReasonTooltip
        v-if="value(permissions, row.key, column.key) !== undefined"
        :reason="isWithheld(row.key, column.key) ? t('accounts.right_not_held') : disabledReason"
        :content-layer="tooltipLayer"
        reason-as-description
      >
        <PermissionCheckbox
          :id="`${idPrefix}-${row.key}-${column.key}`"
          :model-value="value(permissions, row.key, column.key) ?? false"
          :disabled="disabled || isWithheld(row.key, column.key)"
          :aria-label="`${row.label}: ${column.label}`"
          @update:model-value="update(row.key, column.key, $event)"
        />
      </DisabledReasonTooltip>
    </template>
  </PermissionsTable>
</template>
