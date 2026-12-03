import client from './client'
import type { ApiEnvelope, Link } from '@/types'

export async function getLinks(slug: string): Promise<Link[]> {
  const res = await client.get<ApiEnvelope<Link[]>>(`/pages/${slug}/links`)
  return res.data.data
}

export async function createLink(slug: string, data: Partial<Link>): Promise<Link> {
  const res = await client.post<ApiEnvelope<Link>>(`/pages/${slug}/links`, data)
  return res.data.data
}

export async function updateLink(slug: string, id: string, data: Partial<Link>): Promise<Link> {
  const res = await client.put<ApiEnvelope<Link>>(`/pages/${slug}/links/${id}`, data)
  return res.data.data
}

export async function deleteLink(slug: string, id: string): Promise<void> {
  await client.delete(`/pages/${slug}/links/${id}`)
}

export async function bulkLinkAction(
  slug: string,
  action: 'enable' | 'disable' | 'delete',
  linkIds: string[],
): Promise<Link[]> {
  const res = await client.post<ApiEnvelope<{ action: string; links: Link[] }>>(
    `/pages/${slug}/links/bulk`,
    {
      action,
      link_ids: linkIds,
    },
  )

  return res.data.data.links
}

export async function reorderLinks(
  slug: string,
  items: { id: string; sort_order: number }[],
): Promise<void> {
  await client.post(`/pages/${slug}/links/reorder`, { links: items })
}

export async function uploadThumbnail(slug: string, id: string, file: File): Promise<Link> {
  const form = new FormData()
  form.append('thumbnail', file)
  const res = await client.post<ApiEnvelope<Link>>(`/pages/${slug}/links/${id}/thumbnail`, form, {
    headers: { 'Content-Type': 'multipart/form-data' },
  })
  return res.data.data
}

export async function deleteThumbnail(slug: string, id: string): Promise<Link> {
  const res = await client.delete<ApiEnvelope<Link>>(`/pages/${slug}/links/${id}/thumbnail`)
  return res.data.data
}
