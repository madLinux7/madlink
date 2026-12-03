<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useAnalyticsStore } from '@/stores/analytics'
import { usePageStore } from '@/stores/page'

const { t } = useI18n()
const analyticsStore = useAnalyticsStore()
const pageStore = usePageStore()

function onFromChange(e: Event) {
  const from = (e.target as HTMLInputElement).value
  if (pageStore.page) {
    analyticsStore.setDateRange(pageStore.page.slug, from, analyticsStore.dateRange.to)
  }
}

function onToChange(e: Event) {
  const to = (e.target as HTMLInputElement).value
  if (pageStore.page) {
    analyticsStore.setDateRange(pageStore.page.slug, analyticsStore.dateRange.from, to)
  }
}
</script>

<template>
  <div class="card">
    <div class="stats-grid">
      <div class="stat-card stat-card--views">
        <div class="stat-value">{{ analyticsStore.overview?.page_views ?? 0 }}</div>
        <div class="stat-label">{{ t('analytics.page_views') }}</div>
      </div>
      <div class="stat-card stat-card--clicks">
        <div class="stat-value">{{ analyticsStore.overview?.link_clicks ?? 0 }}</div>
        <div class="stat-label">{{ t('analytics.link_clicks') }}</div>
      </div>
    </div>

    <div class="date-range">
      <div class="form-field">
        <label class="madlink-dense-label">{{ t('analytics.from') }}</label>
        <input
          type="date"
          :value="analyticsStore.dateRange.from"
          :disabled="analyticsStore.initialLoading || analyticsStore.refreshing"
          @change="onFromChange"
        />
      </div>
      <div class="form-field">
        <label class="madlink-dense-label">{{ t('analytics.to') }}</label>
        <input
          type="date"
          :value="analyticsStore.dateRange.to"
          :disabled="analyticsStore.initialLoading || analyticsStore.refreshing"
          @change="onToChange"
        />
      </div>
    </div>
  </div>
</template>

<style scoped>
.stats-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 11rem), 1fr));
  gap: 12px;
  margin-bottom: 16px;
}

.stat-card {
  position: relative;
  background: var(--muted);
  border-radius: var(--radius-sm);
  padding: 14px 16px 14px 19px;
  text-align: left;
  overflow: hidden;
}

.stat-card::before {
  content: '';
  position: absolute;
  inset: 0 auto 0 0;
  width: 3px;
  background: var(--data-views);
}

.stat-card--clicks::before {
  background: var(--data-clicks);
}

.stat-value {
  font-family: var(--font-sans);
  font-size: 28px;
  font-weight: 700;
  color: var(--foreground);
  font-variant-numeric: tabular-nums;
  line-height: 1.1;
  overflow-wrap: anywhere;
}

.stat-label {
  font-size: 12px;
  font-weight: 500;
  color: var(--muted-foreground);
  margin-top: 4px;
}

.date-range {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 11rem), 1fr));
  gap: 10px;
  padding-top: 12px;
  border-top: 1px solid var(--border);
}

input:disabled {
  opacity: 0.7;
  cursor: wait;
}

@media (max-width: 410px) {
  .date-range {
    display: flex;
    flex-direction: column;
  }
}
</style>
