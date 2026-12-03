import client from './client'
import type { ApiEnvelope } from '@/types'
import type { QuotaState } from './quota'

export const mediaCategories = [
  'all',
  'profile-image',
  'background',
  'link-thumbnail',
  'unused',
  'multiple',
  'og-image',
] as const
export type MediaCategory = (typeof mediaCategories)[number]
export interface MediaUsage {
  page_id: string
  link_id: string | null
  kind: string
  title: string
  slug: string
  is_published: boolean
  public_url: string | null
  editor_url: string | null
}
export interface MediaItem {
  id: string
  display_name: string
  mime_type: string
  bytes: number
  width: number | null
  height: number | null
  category: string
  unused: boolean
  draft_reserved: boolean
  url: string
  can_delete: boolean
  usages: MediaUsage[]
}
export interface MediaPagination {
  current_page: number
  last_page: number
  total: number
}
export interface MediaSummary {
  quota: QuotaState
  categories: Record<Exclude<MediaCategory, 'all'>, number>
  pending_bytes: number
}
export interface MediaDeletionItem {
  id: string
  display_name: string
  bytes: number
  draft_reserved: boolean
  usages: { id: string; page_id: string; link_id: string | null; kind: string }[]
  pages: { id: string; slug: string; title: string; revisions: number[] }[]
}
export interface MediaDeletionPreview {
  items: MediaDeletionItem[]
  confirmation: string
}
export async function getMedia(
  category: MediaCategory,
  page: number,
  signal?: AbortSignal,
  search = '',
) {
  const response = await client.get<
    ApiEnvelope<{ items: MediaItem[]; pagination: MediaPagination }>
  >('/account/media', { params: { category, page, ...(search ? { search } : {}) }, signal })
  return response.data.data
}
export async function getMediaSummary(signal?: AbortSignal) {
  const response = await client.get<ApiEnvelope<MediaSummary>>('/account/media/summary', { signal })
  return response.data.data
}
export async function previewMediaDeletion(ids?: string[]) {
  const response = await client.post<ApiEnvelope<MediaDeletionPreview>>(
    ids ? '/account/media/deletion-preview' : '/account/media/unused-preview',
    ids ? { ids } : {},
  )
  return response.data.data
}
export async function deleteMedia(preview: MediaDeletionPreview) {
  const response = await client.delete<ApiEnvelope<{ pending: string[] }>>('/account/media', {
    data: { ids: preview.items.map((item) => item.id), confirmation: preview.confirmation },
  })
  return response.data.data
}

export type MediaKind = 'profile-image' | 'og-image' | 'background' | 'link-thumbnail'
export interface PickerMediaItem extends MediaItem {
  can_reuse: boolean
}
export interface StagedMedia {
  key: string
  url: string
  mime_type: string | null
}
export async function getPageMedia(
  slug: string,
  kind: MediaKind,
  page: number,
  signal?: AbortSignal,
  search = '',
) {
  const response = await client.get<
    ApiEnvelope<{ items: PickerMediaItem[]; pagination: MediaPagination }>
  >(`/pages/${slug}/media`, { params: { kind, page, ...(search ? { search } : {}) }, signal })
  return response.data.data
}
export async function reserveMedia(
  slug: string,
  kind: MediaKind,
  mediaId: string,
): Promise<StagedMedia> {
  const response = await client.post<ApiEnvelope<StagedMedia>>(
    `/pages/${slug}/media-reservations`,
    { kind, media_id: mediaId },
  )
  return response.data.data
}
export async function releaseMediaReservation(slug: string, key: string) {
  await client.delete(`/pages/${slug}/media-reservations/${key}`)
}
export async function renewMediaReservation(slug: string, key: string) {
  await client.patch(`/pages/${slug}/media-reservations/${key}`)
}
