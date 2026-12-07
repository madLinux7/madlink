import client from './client'
import { i18n } from '@/i18n'
import type { ApiEnvelope, DraftLink, Page, PageRevisions } from '@/types'
import type { ResolvedThemeFont } from '@/utils/fonts'
import type { MediaKind } from './media'
import type { PersistableDraftLink, PreviewLinkDelta } from './pageDraftPayload'

export type { PersistableDraftLink } from './pageDraftPayload'

export interface PageContentPayload {
  revisions: PageRevisions
  force?: boolean
  profile?: Partial<Page>
  design?: Partial<Page>
  support?: { support_links: Page['support_links'] }
  links?: {
    forward_utms?: boolean
    items: (PersistableDraftLink | { id?: string; thumbnail_asset_key: string | null })[]
  }
  legal?: { ids: string[] }
}

export interface PreviewRenderPayload {
  revision: number
  page?: Partial<Page>
  links?: DraftLink[]
  link_delta?: PreviewLinkDelta
  legal_ids?: string[]
  fast_media?: {
    image_url?: string | null
    background_url?: string | null
    background_mime_type?: string | null
  }
  fast_theme?: {
    avatar_border_radius?: string | null
    gradient_css?: string | null
    fonts?: { head: ResolvedThemeFont; body: ResolvedThemeFont }
  }
}

export async function getAllPages(): Promise<Page[]> {
  const res = await client.get<ApiEnvelope<Page[]>>('/pages')
  return res.data.data
}

/** Validates a new page's slug instance-wide without creating the page; rejects with the 422 envelope. */
export async function validateNewPageSlug(slug: string): Promise<void> {
  await client.post('/pages', { slug }, { headers: { Precognition: 'true', 'Precognition-Validate-Only': 'slug' } })
}

export async function createPage(slug: string, theme: string): Promise<Page> {
  const res = await client.post<ApiEnvelope<Page>>('/pages', { slug, theme })
  return res.data.data
}

export async function deletePage(slug: string): Promise<void> {
  await client.delete(`/pages/${slug}`)
}

export async function getPage(slug: string): Promise<Page> {
  const res = await client.get<ApiEnvelope<Page>>(`/pages/${slug}`)
  return res.data.data
}

export async function updatePage(slug: string, data: Partial<Page>): Promise<Page> {
  const res = await client.put<ApiEnvelope<Page>>(`/pages/${slug}`, data)
  return res.data.data
}

export async function savePageContent(
  slug: string,
  data: PageContentPayload,
  idempotencyKey: string,
): Promise<Page> {
  const res = await client.patch<ApiEnvelope<Page>>(`/pages/${slug}/content`, data, {
    headers: { 'Idempotency-Key': idempotencyKey, 'Accept-Language': i18n.global.locale.value },
  })
  return res.data.data
}

export async function renderPagePreview(
  slug: string,
  data: PreviewRenderPayload,
  signal?: AbortSignal,
): Promise<{ revision: number; html: string }> {
  const { fast_media: _fastMedia, fast_theme: _fastTheme, links: _links, ...requestData } = data
  const res = await client.post<ApiEnvelope<{ revision: number; html: string }>>(
    `/pages/${slug}/preview/render`,
    requestData,
    { signal },
  )
  return res.data.data
}

export async function stageMedia(
  slug: string,
  kind: MediaKind,
  file: File | string,
  originalName?: string,
): Promise<{ key: string; url: string; mime_type: string | null }> {
  const form = new FormData()
  if (typeof file === 'string') form.append('source_key', file)
  else form.append('file', file)
  if (originalName !== undefined) form.append('original_name', originalName)
  const res = await client.post<
    ApiEnvelope<{ key: string; url: string; mime_type: string | null }>
  >(`/pages/${slug}/temporary-assets/${kind}`, form, {
    headers: { 'Content-Type': 'multipart/form-data' },
  })
  return res.data.data
}

export async function prepareImageSource(
  slug: string,
  file: File,
): Promise<{ key: string; url: string; mime_type: string }> {
  const form = new FormData()
  form.append('file', file)
  return (
    await client.post<ApiEnvelope<{ key: string; url: string; mime_type: string }>>(
      `/pages/${slug}/temporary-assets/image-source`,
      form,
      { headers: { 'Content-Type': 'multipart/form-data' } },
    )
  ).data.data
}

export async function stageRemoteMedia(
  slug: string,
  kind: 'profile-image' | 'link-thumbnail',
  url: string,
): Promise<{ key: string; url: string }> {
  const res = await client.post<ApiEnvelope<{ key: string; url: string }>>(
    `/pages/${slug}/temporary-assets/${kind}/remote`,
    { url },
  )
  return res.data.data
}

export async function stageFavicon(
  slug: string,
  url: string,
): Promise<{ key: string | null; url: string; persistent: boolean }> {
  const res = await client.post<
    ApiEnvelope<{ key: string | null; url: string; persistent: boolean }>
  >(`/pages/${slug}/temporary-assets/favicon`, { url })
  return res.data.data
}

export interface LinkMetadata {
  title: string | null
  thumbnail: { asset_key: string; url: string } | null
}

export async function resolveLinkMetadata(
  slug: string,
  url: string,
  signal?: AbortSignal,
): Promise<LinkMetadata> {
  const res = await client.post<ApiEnvelope<LinkMetadata>>(
    `/pages/${slug}/links/metadata`,
    { url },
    { signal },
  )
  return res.data.data
}
