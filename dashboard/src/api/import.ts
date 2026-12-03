import client from './client'
import type {
  ApiEnvelope,
  Link,
  ScrapeResult,
  ImportLink,
  FullScrapeResult,
  Page,
  ScrapedProfile,
} from '@/types'

export async function scrapeLinks(
  slug: string,
  url: string,
  scrapeThumbnails: boolean,
): Promise<FullScrapeResult> {
  const res = await client.post<ApiEnvelope<FullScrapeResult>>(`/pages/${slug}/links/scrape`, {
    url,
    scrape_thumbnails: scrapeThumbnails,
  })
  return res.data.data
}

export async function importLinks(
  slug: string,
  links: ImportLink[],
  importThumbnails: boolean,
): Promise<Link[]> {
  const res = await client.post<ApiEnvelope<Link[]>>(`/pages/${slug}/links/import`, {
    links,
    import_thumbnails: importThumbnails,
  })
  return res.data.data
}

export interface SetupImportPayload {
  import_picture: boolean
  import_name: boolean
  import_description: boolean
  import_seo_title: boolean
  import_seo_description: boolean
  import_social_links: boolean
  import_links: boolean
  profile: ScrapedProfile
  links: ScrapeResult[]
}

export async function setupImport(slug: string, payload: SetupImportPayload): Promise<Page> {
  const res = await client.post<ApiEnvelope<Page>>(`/pages/${slug}/setup-import`, payload)
  return res.data.data
}
