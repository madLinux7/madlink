import client from './client'
import type { ApiEnvelope, Legal, LegalType, PrivacyConfig } from '@/types'

export async function getLegals(type?: LegalType): Promise<Legal[]> {
  const params = type ? { type } : {}
  const res = await client.get<ApiEnvelope<Legal[]>>('/legals', { params })
  return res.data.data
}

export async function getLegal(id: string): Promise<Legal> {
  const res = await client.get<ApiEnvelope<Legal>>(`/legals/${id}`)
  return res.data.data
}

export async function createLegal(data: Partial<Legal>): Promise<Legal> {
  const res = await client.post<ApiEnvelope<Legal>>('/legals', data)
  return res.data.data
}

export async function updateLegal(id: string, data: Partial<Legal>): Promise<Legal> {
  const res = await client.put<ApiEnvelope<Legal>>(`/legals/${id}`, data)
  return res.data.data
}

export async function deleteLegal(id: string, affectedPageIds: string[] = []): Promise<void> {
  await client.delete(`/legals/${id}`, {
    data: affectedPageIds.length ? { force: true, affected_page_ids: affectedPageIds } : undefined,
  })
}

export async function assignToPage(slug: string, legalId: string): Promise<Legal> {
  const res = await client.post<ApiEnvelope<Legal>>(`/pages/${slug}/legals/${legalId}/assign`)
  return res.data.data
}

export async function unassignFromPage(slug: string, legalId: string): Promise<void> {
  await client.delete(`/pages/${slug}/legals/${legalId}/assign`)
}

export async function syncLegals(slug: string, legalIds: string[]): Promise<void> {
  await client.post(`/pages/${slug}/legals/sync`, { legal_ids: legalIds })
}

export async function getPageAssignment(slug: string): Promise<Record<string, Legal> | null> {
  const res = await client.get<ApiEnvelope<Record<string, Legal> | null>>(`/pages/${slug}/legal`)
  return res.data.data
}

export async function getPageOptions(slug: string): Promise<Legal[]> {
  const res = await client.get<ApiEnvelope<Legal[]>>(`/pages/${slug}/legal-options`)
  return res.data.data
}

export async function previewImprint(draft: Partial<Legal>, lang: 'de' | 'en'): Promise<string> {
  const res = await client.post<ApiEnvelope<{ html: string }>>('/legals/preview/imprint', {
    ...draft,
    lang,
  })
  return res.data.data.html
}

export async function previewPrivacy(
  config: PrivacyConfig,
  lang: 'de' | 'en' = 'de',
  pageSlug?: string,
): Promise<string> {
  const res = await client.post<ApiEnvelope<{ html: string }>>('/legals/preview/privacy', {
    privacy_config: config,
    lang,
    page_slug: pageSlug,
  })
  return res.data.data.html
}

export async function confirmInfrastructureReview(id: string, revision: number): Promise<Legal> {
  const res = await client.post<ApiEnvelope<Legal>>(`/legals/${id}/infrastructure-review`, {
    revision,
  })
  return res.data.data
}
