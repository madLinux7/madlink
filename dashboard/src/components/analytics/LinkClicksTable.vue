<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAnalyticsStore } from '@/stores/analytics'
import { Tag } from '@lucide/vue'

const { t } = useI18n()
const analyticsStore = useAnalyticsStore()

const maxClicks = computed(() => Math.max(1, ...analyticsStore.clicks.map((l) => l.clicks)))
</script>

<template>
  <BorderHeadingCard
    :icon="Tag"
    :title="t('analytics.per_link')"
    :description="t('analytics.per_link_desc')"
  >
    <div class="table">
      <div
        v-for="item in analyticsStore.clicks"
        :key="item.link_id"
        class="table-row"
      >
        <div class="table-row__info">
          <span class="table-row__title">{{ item.title }}</span>
          <span class="table-row__url">{{ item.url }}</span>
        </div>
        <div class="table-row__bar-col">
          <div class="bar-track">
            <div
              class="bar-fill"
              :style="{ width: `${(item.clicks / maxClicks) * 100}%` }"
            />
          </div>
          <span class="table-row__count">{{ item.clicks }}</span>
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
  min-height: 48px;
  padding-block: 8px;
  border-bottom: 1px solid var(--border);
}

.table-row:last-child {
  border-bottom: 0;
}

.table-row__info {
  flex: 1;
  overflow: hidden;
}

.table-row__title {
  display: block;
  font-size: 14px;
  font-weight: 500;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.table-row__url {
  display: block;
  font-size: 11px;
  color: var(--muted-foreground);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.table-row__bar-col {
  display: flex;
  align-items: center;
  gap: 8px;
  width: 40%;
  flex-shrink: 0;
}

.bar-track {
  flex: 1;
  height: 6px;
  background: var(--secondary);
  border-radius: 3px;
  overflow: hidden;
}

.bar-fill {
  height: 100%;
  background: var(--data-views);
  border-radius: 3px;
  min-width: 2px;
  transition: width 300ms ease;
}

.table-row__count {
  font-size: 12px;
  font-weight: 600;
  color: var(--muted-foreground);
  min-width: 24px;
  text-align: right;
  font-family: var(--font-sans);
  font-variant-numeric: tabular-nums;
}
</style>
