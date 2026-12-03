import client from './client'
import type { PageAccessRecord } from './accounts'
import type { ApiEnvelope } from '@/types'

export interface TransferPreview {
  page: { id: string; slug: string; title: string }
  source: { id: string; name: string }
  target: { id: string; name: string }
  grants: (PageAccessRecord & { user_id: string; user: { id: string; name: string } | null })[]
  media: {
    id: string
    name: string
    bytes: number
    blocking_pages: { id: string; title: string; slug: string }[]
    blocking_drafts: { id: string; page_id: string | null }[]
    unavailable: boolean
  }[]
  drafts: { id: string; bytes: number }[]
  growth: Record<string, number>
  quotas: Record<string, { usage: number; limit: number | null }>
  exceeded: string[]
  allowed: boolean
  confirmation: string
}
export interface DeletionPreview {
  allowed: boolean
  blockers: Record<
    string,
    {
      id: string
      slug?: string
      title?: string
      display_name?: string
      name?: string
      email?: string
      original_name?: string
      kind?: string
    }[]
  >
}
export async function previewTransfer(pageId: string, ownerId: string): Promise<TransferPreview> {
  const response = await client.post<ApiEnvelope<TransferPreview>>(
    `/page-assignments/${pageId}/preview`,
    { owner_user_id: ownerId },
  )
  return response.data.data
}
export async function transferPage(
  pageId: string,
  ownerId: string,
  confirmation: string,
): Promise<void> {
  await client.put(`/page-assignments/${pageId}`, { owner_user_id: ownerId, confirmation })
}
export async function moveEmployee(id: string, ownerId: string): Promise<void> {
  await client.put(`/accounts/${id}/membership`, { owner_user_id: ownerId })
}
export async function deletionPreview(id: string): Promise<DeletionPreview> {
  const response = await client.get<ApiEnvelope<DeletionPreview>>(
    `/accounts/${id}/deletion-preview`,
  )
  return response.data.data
}
