<script setup lang="ts">
import { PhChartPolar } from '@phosphor-icons/vue'
import { onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAnalyticsStore } from '@/stores/analytics'
import { usePageStore } from '@/stores/page'
import OverviewStats from './OverviewStats.vue'
import DailyChart from './DailyChart.vue'
import LinkClicksTable from './LinkClicksTable.vue'
import UtmTable from './UtmTable.vue'
import ReferrersTable from './ReferrersTable.vue'
import CountriesTable from './CountriesTable.vue'
import PageHeading from '@/components/ui/PageHeading.vue'

const { t } = useI18n()
const analyticsStore = useAnalyticsStore()
const pageStore = usePageStore()

onMounted(() => {
  if (pageStore.page) {
    analyticsStore.fetchAll(pageStore.page.slug)
  }
})
</script>

<template>
  <div class="v-stack">
    <PageHeading
      :icon="PhChartPolar"
      :title="t('nav.analytics')"
      :description="t('page_heading.analytics_desc')"
    />

    <div
      v-if="analyticsStore.initialLoading && !analyticsStore.overview"
      class="analytics-loading"
    >
      {{ t('common.loading') }}
    </div>
    <template v-else>
      <OverviewStats />
      <DailyChart
        v-if="analyticsStore.overview?.daily?.length"
        :daily="analyticsStore.overview.daily"
      />
      <LinkClicksTable v-if="analyticsStore.clicks.length" />

      <div
        class="utm-grid"
        v-if="analyticsStore.utms"
      >
        <UtmTable
          v-if="analyticsStore.utms.campaigns.length"
          :title="t('analytics.top_campaigns')"
          :data="analyticsStore.utms.campaigns"
        />
        <UtmTable
          v-if="analyticsStore.utms.sources.length"
          :title="t('analytics.top_sources')"
          :data="analyticsStore.utms.sources"
        />
        <UtmTable
          v-if="analyticsStore.utms.mediums.length"
          :title="t('analytics.top_mediums')"
          :data="analyticsStore.utms.mediums"
        />
        <UtmTable
          v-if="analyticsStore.utms.terms.length"
          :title="t('analytics.top_terms')"
          :data="analyticsStore.utms.terms"
        />
        <UtmTable
          v-if="analyticsStore.utms.contents.length"
          :title="t('analytics.top_content')"
          :data="analyticsStore.utms.contents"
        />
        <ReferrersTable v-if="analyticsStore.referrers.length" />
        <CountriesTable v-if="analyticsStore.countries.length" />
      </div>

      <div
        v-if="!analyticsStore.initialLoading && !analyticsStore.overview?.page_views"
        class="analytics-empty"
      >
        {{ t('analytics.no_data') }}
      </div>
    </template>
  </div>
</template>

<style scoped>
.utm-grid {
  display: flex;
  flex-wrap: wrap;
  gap: 16px;
}

/* Cards in a row share its width, so a last row with fewer cards leaves no gap. */
.utm-grid > * {
  flex: 1 1 300px;
  min-width: 0;
}

.analytics-loading,
.analytics-empty {
  text-align: center;
  color: var(--muted-foreground);
  padding: 40px 0;
  font-size: 14px;
}
</style>
