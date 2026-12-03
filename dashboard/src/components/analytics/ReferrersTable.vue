<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAnalyticsStore } from '@/stores/analytics'
import { Radio } from '@lucide/vue'

const { t } = useI18n()
const analyticsStore = useAnalyticsStore()

const maxCount = computed(() => Math.max(1, ...analyticsStore.referrers.map((r) => r.count)))
</script>

<template>
  <BorderHeadingCard
    :icon="Radio"
    :title="t('analytics.referrers')"
    :description="t('analytics.referrers_desc')"
  >
    <div class="table">
      <div
        v-for="item in analyticsStore.referrers"
        :key="item.referrer ?? '__direct__'"
        class="table-row"
      >
        <span class="table-row__label">
          {{ item.referrer ?? t('analytics.direct') }}
        </span>
        <div class="bar-col">
          <div class="bar-track">
            <div
              class="bar-fill"
              :style="{ width: `${(item.count / maxCount) * 100}%` }"
            />
          </div>
          <span class="count">{{ item.count }}</span>
        </div>
      </div>
    </div>
  </BorderHeadingCard>
</template>

<style scoped>
.table {
  display: flex;
  flex-direction: column;
}

.table-row {
  display: flex;
  align-items: center;
  gap: 12px;
  min-height: 42px;
  padding-block: 7px;
  border-bottom: 1px solid var(--border);
}

.table-row:last-child {
  border-bottom: 0;
}

.table-row__label {
  flex: 1;
  font-size: 14px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.bar-col {
  display: flex;
  align-items: center;
  gap: 8px;
  width: 45%;
  flex-shrink: 0;
}

.bar-track {
  flex: 1;
  height: 5px;
  background: var(--secondary);
  border-radius: 3px;
  overflow: hidden;
}

.bar-fill {
  height: 100%;
  background: var(--data-source);
  border-radius: 3px;
  min-width: 2px;
}

.count {
  font-size: 12px;
  color: var(--muted-foreground);
  min-width: 24px;
  text-align: right;
  font-family: var(--font-sans);
  font-variant-numeric: tabular-nums;
}
</style>
