<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { quotaKeys, type AccountQuota } from '@/api/quota'
import { bytesToHumanReadable } from '@/utils/bytesToHumanReadable'

defineProps<{ quota: AccountQuota; compact?: boolean }>()
const { t, n } = useI18n()
function formatValue(key: string, value: number): string {
  return key === 'storage_bytes' ? bytesToHumanReadable(value) : n(value)
}
</script>

<template>
  <div
    class="quota-summary"
    :class="{ compact }"
  >
    <div
      v-for="key in compact ? (['pages', 'links'] as const) : quotaKeys"
      :key="key"
      class="quota-stat"
    >
      <strong>{{ t(`quota.names.${key}`) }}</strong>
      <span
        >{{
          quota.quotas[key].usage_available
            ? formatValue(key, quota.quotas[key].usage!)
            : t('quota.unavailable')
        }}
        /
        <!-- Single infinity Symbol instead of i18n key -->
        {{
          quota.quotas[key].limit === null ? '∞' : formatValue(key, quota.quotas[key].limit!)
        }}</span
      >
    </div>
    <p
      v-if="!compact"
      class="section-desc"
    >
      {{
        t('quota.storage_breakdown', {
          permanent: formatValue('storage_bytes', quota.quotas.storage_bytes.permanent ?? 0),
          reserved: formatValue('storage_bytes', quota.quotas.storage_bytes.reserved ?? 0),
          remaining:
            quota.quotas.storage_bytes.limit === null
              ? '∞'
              : formatValue('storage_bytes', quota.quotas.storage_bytes.remaining ?? 0),
        })
      }}
    </p>
  </div>
</template>

<style scoped>
.quota-summary {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
}
.quota-stat {
  display: grid;
  gap: 4px;
  min-width: 0;
  overflow-wrap: anywhere;
}
small,
p {
  color: var(--muted-foreground);
}
p {
  grid-column: 1 / -1;
  margin: 0;
}
@media (max-width: 480px) {
  .quota-summary {
    grid-template-columns: 1fr;
  }
}
</style>
