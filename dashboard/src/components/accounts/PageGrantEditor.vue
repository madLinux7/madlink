<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import type { PageAccessRecord } from '@/api/accounts'
import DisabledReasonTooltip from '@/components/ui/DisabledReasonTooltip.vue'
import PermissionCheckbox from '@/components/ui/PermissionCheckbox.vue'
import PermissionsTable from '@/components/ui/PermissionsTable.vue'
import MadlinkSelectField from '@/components/ui/MadlinkSelectField.vue'
const props = withDefaults(
  defineProps<{
    pages: { id: string; title: string; slug: string }[]
    disabled?: boolean
    idPrefix?: string
    readonly?: boolean
    /** The most rights each page may get. With it, the selection marks pages that have rights. */
    limits?: PageAccessRecord[]
    contentLayer?: number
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
  ...(access.value?.can_upload_images === undefined
    ? []
    : [{ key: 'can_upload_images', label: t('accounts.upload_images') }]),
])
const options = computed(() =>
  props.pages.map((page) => ({
    value: page.id,
    label: `${page.title} · /${page.slug}${props.limits && hasRights(page.id) ? ` · ${t('accounts.page_has_rights')}` : ''}`,
  })),
)
watch(
  () => props.pages,
  (pages) => {
    if (!pages.some((page) => page.id === selectedId.value)) selectedId.value = pages[0]?.id ?? ''
  },
  { immediate: true },
)
const access = computed(() => grants.value.find((grant) => grant.page_id === selectedId.value))
const limit = computed(() => props.limits?.find((grant) => grant.page_id === selectedId.value))
function hasRights(pageId: string): boolean {
  const grant = grants.value.find((item) => item.page_id === pageId)
  return (
    grant !== undefined &&
    (scopes.some((scope) => grant[scope] !== 'none') ||
      grant.can_change_slug ||
      Boolean(grant.can_upload_images))
  )
}
function isSwitch(key: string): key is 'can_change_slug' | 'can_upload_images' {
  return key === 'can_change_slug' || key === 'can_upload_images'
}
function checked(from: PageAccessRecord | undefined, key: string, column: string): boolean {
  if (isSwitch(key)) return column === 'write' && Boolean(from?.[key])
  const level = from?.[key as Scope] ?? 'none'
  return column === 'read' ? level !== 'none' : level === 'write'
}
function isApplicable(key: string, column: string): boolean {
  return isSwitch(key) ? column === 'write' : key !== 'analytics' || column === 'read'
}
function isWithheld(key: string, column: string): boolean {
  return props.limits !== undefined && !checked(limit.value, key, column)
}
function update(key: string, column: string, value: boolean): void {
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
  if (isSwitch(key)) grant[key] = value
  else {
    const scope = key as Scope
    if (scope === 'analytics') grant.analytics = value ? 'read' : 'none'
    else if (column === 'write') grant[scope] = value ? 'write' : 'read'
    else grant[scope] = value ? (grant[scope] === 'write' ? 'write' : 'read') : 'none'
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
      :content-layer="contentLayer"
    />
    <Transition name="collapse">
      <div v-if="selectedId">
        <PermissionsTable
          :action-label="t('accounts.permission_rights')"
          :columns="columns"
          :rows="rows"
        >
          <template #cell="{ row, column }">
            <DisabledReasonTooltip
              :reason="
                isApplicable(row.key, column.key) && isWithheld(row.key, column.key)
                  ? t('accounts.right_not_held')
                  : null
              "
              :content-layer="contentLayer"
              reason-as-description
            >
              <PermissionCheckbox
                :id="`${idPrefix}-permission-${row.key}-${column.key}`"
                :model-value="checked(access, row.key, column.key)"
                :disabled="
                  disabled ||
                  !isApplicable(row.key, column.key) ||
                  isWithheld(row.key, column.key)
                "
                :aria-label="`${row.label}: ${column.label}`"
                @update:model-value="update(row.key, column.key, $event)"
              />
            </DisabledReasonTooltip>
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
</style>
