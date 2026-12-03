<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { ChartNoAxesColumnIncreasing } from '@lucide/vue'
import type { DailyEntry } from '@/types'

const props = defineProps<{ daily: DailyEntry[] }>()
const { t } = useI18n()

const maxValue = computed(() => Math.max(1, ...props.daily.flatMap((d) => [d.views, d.clicks])))

function barHeight(val: number): string {
  return `${Math.max(2, (val / maxValue.value) * 120)}px`
}

function formatDate(iso: string): string {
  return new Date(iso).toLocaleDateString(undefined, { month: '2-digit', day: '2-digit' })
}
</script>

<template>
  <BorderHeadingCard
    :icon="ChartNoAxesColumnIncreasing"
    :title="t('analytics.daily')"
    :description="t('analytics.daily_desc')"
  >
    <div class="chart-scroll">
      <div class="chart-bars">
        <div
          v-for="day in daily"
          :key="day.date"
          class="chart-day"
        >
          <div class="chart-day__bars">
            <div
              class="chart-bar chart-bar--views"
              :style="{ height: barHeight(day.views) }"
              :title="`${day.date}: ${day.views} views`"
            />
            <div
              class="chart-bar chart-bar--clicks"
              :style="{ height: barHeight(day.clicks) }"
              :title="`${day.date}: ${day.clicks} clicks`"
            />
          </div>
          <div class="chart-day__label">{{ formatDate(day.date) }}</div>
        </div>
      </div>
    </div>

    <div class="chart-legend">
      <span class="legend-item legend-item--views">{{ t('analytics.page_views') }}</span>
      <span class="legend-item legend-item--clicks">{{ t('analytics.link_clicks') }}</span>
    </div>
  </BorderHeadingCard>
</template>

<style scoped>
.chart-scroll {
  overflow: scroll hidden;
  padding-bottom: 4px;
}

.chart-bars {
  display: flex;
  align-items: flex-end;
  gap: 4px;
  min-width: max-content;
  height: 148px;
  padding-top: 12px;
}

.chart-day {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
}

.chart-day__bars {
  display: flex;
  align-items: flex-end;
  gap: 2px;
}

.chart-bar {
  width: 8px;
  border-radius: 2px 2px 0 0;
  transition: opacity var(--transition);
}

.chart-bar:hover {
  opacity: 0.8;
}

.chart-bar--views {
  background: var(--data-views);
}

.chart-bar--clicks {
  background: var(--data-clicks);
}

.chart-day__label {
  font-size: 9px;
  color: var(--muted-foreground);
  white-space: nowrap;
  transform: rotate(-45deg);
  transform-origin: center;
  margin-top: 8px;
}

.chart-legend {
  display: flex;
  gap: 16px;
  margin-top: 12px;
  padding-top: 8px;
  border-top: 1px solid var(--border);
}

.legend-item {
  font-size: 11px;
  color: var(--muted-foreground);
  display: flex;
  align-items: center;
  gap: 5px;
}

.legend-item::before {
  content: '';
  width: 10px;
  height: 10px;
  border-radius: 2px;
  flex-shrink: 0;
}

.legend-item--views::before {
  background: var(--data-views);
}

.legend-item--clicks::before {
  background: var(--data-clicks);
}
</style>
