import { defineStore } from 'pinia'
import { ref } from 'vue'
import * as analyticsApi from '@/api/analytics'
import type { AnalyticsOverview, AnalyticsLink, AnalyticsReferrer, AnalyticsCountry } from '@/types'

function defaultFrom(): string {
  const d = new Date()
  d.setDate(d.getDate() - 30)
  return d.toISOString().slice(0, 10)
}

function defaultTo(): string {
  return new Date().toISOString().slice(0, 10)
}

export const useAnalyticsStore = defineStore('analytics', () => {
  const overview = ref<AnalyticsOverview | null>(null)
  const clicks = ref<AnalyticsLink[]>([])
  const referrers = ref<AnalyticsReferrer[]>([])
  const countries = ref<AnalyticsCountry[]>([])
  const utms = ref<import('@/types').AnalyticsUtms | null>(null)
  const dateRange = ref({ from: defaultFrom(), to: defaultTo() })
  const initialLoading = ref(false)
  const refreshing = ref(false)

  async function fetchAll(slug: string): Promise<void> {
    const hasLoadedData = overview.value !== null

    if (hasLoadedData) {
      refreshing.value = true
    } else {
      initialLoading.value = true
    }

    try {
      const { from, to } = dateRange.value
      const [ov, cl, refData, co, u] = await Promise.all([
        analyticsApi.getOverview(slug, from, to),
        analyticsApi.getClicks(slug, from, to),
        analyticsApi.getReferrers(slug, from, to),
        analyticsApi.getCountries(slug, from, to),
        analyticsApi.getUtms(slug, from, to),
      ])
      overview.value = ov
      clicks.value = cl.links
      referrers.value = refData.referrers
      countries.value = co.countries
      utms.value = u
    } finally {
      initialLoading.value = false
      refreshing.value = false
    }
  }

  async function setDateRange(slug: string, from: string, to: string): Promise<void> {
    dateRange.value = { from, to }
    await fetchAll(slug)
  }

  return {
    overview,
    clicks,
    referrers,
    countries,
    utms,
    dateRange,
    initialLoading,
    refreshing,
    fetchAll,
    setDateRange,
  }
})
