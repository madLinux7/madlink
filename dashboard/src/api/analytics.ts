import client from './client'
import type {
  ApiEnvelope,
  AnalyticsOverview,
  AnalyticsLink,
  AnalyticsReferrer,
  AnalyticsCountry,
} from '@/types'

function dateParams(from?: string, to?: string): Record<string, string> {
  const params: Record<string, string> = {}
  if (from) params.from = from
  if (to) params.to = to
  return params
}

export async function getOverview(
  slug: string,
  from?: string,
  to?: string,
): Promise<AnalyticsOverview> {
  const res = await client.get<ApiEnvelope<AnalyticsOverview>>(
    `/pages/${slug}/analytics/overview`,
    {
      params: dateParams(from, to),
    },
  )
  return res.data.data
}

export async function getClicks(
  slug: string,
  from?: string,
  to?: string,
): Promise<{ links: AnalyticsLink[] }> {
  const res = await client.get<ApiEnvelope<{ links: AnalyticsLink[] }>>(
    `/pages/${slug}/analytics/clicks`,
    {
      params: dateParams(from, to),
    },
  )
  return res.data.data
}

export async function getReferrers(
  slug: string,
  from?: string,
  to?: string,
): Promise<{ referrers: AnalyticsReferrer[] }> {
  const res = await client.get<ApiEnvelope<{ referrers: AnalyticsReferrer[] }>>(
    `/pages/${slug}/analytics/referrers`,
    { params: dateParams(from, to) },
  )
  return res.data.data
}

export async function getCountries(
  slug: string,
  from?: string,
  to?: string,
): Promise<{ countries: AnalyticsCountry[] }> {
  const res = await client.get<ApiEnvelope<{ countries: AnalyticsCountry[] }>>(
    `/pages/${slug}/analytics/countries`,
    { params: dateParams(from, to) },
  )
  return res.data.data
}

export async function getUtms(
  slug: string,
  from?: string,
  to?: string,
): Promise<import('@/types').AnalyticsUtms> {
  const res = await client.get<ApiEnvelope<import('@/types').AnalyticsUtms>>(
    `/pages/${slug}/analytics/utms`,
    { params: dateParams(from, to) },
  )
  return res.data.data
}
