import client from './client'
import type { ApiEnvelope, ThemePreset } from '@/types'

export interface MarketplaceTag {
  id: string
  label: string
}
export interface RepositoryMetadata {
  stars: number | null
  owner: string | null
  avatar_url: string | null
  checked_at: string | null
}
export interface MarketplaceFilters {
  q: string
  tag: string | null
  catalog_origin: 'official' | 'community' | null
  locale: 'de' | 'en'
}
export interface MarketplaceNavigation {
  query: string
  tag: string
  origin: string
  catalogPage: number
  localPage: number
  scrollTop: number
  tagScrollLeft: number
}
export interface PresentationImage {
  path: string
  url: string
  thumbnail: boolean
  alt: string
}
export interface ThemePresentation {
  revision: number
  identity: {
    source: 'installed' | 'catalog'
    slug: string
    theme_version: number
    repository_url: string | null
    snapshot?: string
    commit?: string
  }
  summary: string | null
  tags: MarketplaceTag[]
  gallery: PresentationImage[]
  readme_html: string | null
  readme_language: 'de' | 'en' | null
  repository: RepositoryMetadata | null
}
export type PresentationSelection =
  { source: 'installed' } | { source: 'catalog'; theme_version: number }
export type MarketplaceInstalled = Omit<ThemePreset, 'default_config' | 'reset_config'> &
  Partial<Pick<ThemePreset, 'default_config' | 'reset_config'>>

export interface MarketplaceVersion {
  theme_version: number
  repository_url: string
  commit: string
  license: string | null
  madlink_min_version: string | null
  author: string | null
  compatible: boolean
  metadata_available: boolean
  preview_gradient: string | null
  preview_image_url: string | null
  can_install: boolean
}

export interface ThemeUsage {
  pages: { id: string; title: string; slug: string }[]
  foreign_usage: boolean
}

export interface MarketplaceTheme {
  slug: string
  name: string
  origin: 'official' | 'community' | 'local'
  core: boolean
  installed: MarketplaceInstalled | null
  card: {
    summary: string | null
    tags: MarketplaceTag[]
    author: string | null
    repository: RepositoryMetadata
  }
  installed_valid: boolean
  versions: MarketplaceVersion[]
  actions: { install: boolean; uninstall: boolean }
  usage: ThemeUsage | null
}

export interface MarketplaceCatalog {
  catalog: {
    revision: string | null
    last_checked_at: string | null
    last_error: string | null
    historical: boolean
  }
  groups: Record<'official' | 'community' | 'local', MarketplaceTheme[]>
  facets: { tags: MarketplaceTag[] }
  filters: MarketplaceFilters
}

export async function getMarketplace(
  filters?: Partial<MarketplaceFilters>,
): Promise<MarketplaceCatalog> {
  return (
    await client.get<ApiEnvelope<MarketplaceCatalog>>('/themes/marketplace', { params: filters })
  ).data.data
}

export async function getMarketplaceTheme(slug: string): Promise<MarketplaceTheme> {
  return (
    await client.get<ApiEnvelope<MarketplaceTheme>>(
      `/themes/marketplace/${encodeURIComponent(slug)}`,
    )
  ).data.data
}

export async function installTheme(
  slug: string,
  theme_version: number,
  catalogRevision: string,
): Promise<MarketplaceTheme> {
  return (
    await client.post<ApiEnvelope<MarketplaceTheme>>('/themes/install', {
      slug,
      theme_version,
      catalog_revision: catalogRevision,
    })
  ).data.data
}

export async function uninstallTheme(slug: string): Promise<void> {
  await client.delete(`/themes/${encodeURIComponent(slug)}`)
}

export async function getThemeUsage(slug: string): Promise<ThemeUsage> {
  return (await client.get<ApiEnvelope<ThemeUsage>>(`/themes/${encodeURIComponent(slug)}/usage`))
    .data.data
}

export async function refreshCatalog(): Promise<void> {
  await client.post('/themes/catalog/refresh')
}

export async function getThemePresentation(
  slug: string,
  selection: PresentationSelection,
  locale: 'de' | 'en',
): Promise<ThemePresentation> {
  return (
    await client.get<ApiEnvelope<ThemePresentation>>(
      `/themes/marketplace/${encodeURIComponent(slug)}/presentation`,
      { params: { ...selection, locale } },
    )
  ).data.data
}

export interface ThemeUpdateTarget {
  slug: string
  theme_version: number
  catalog_revision: string
  fingerprint: string
}

export interface ThemeUpdateCandidate {
  slug: string
  installed_version: number
  target_version: number
  catalog_revision: string
  fingerprint: string
  locally_modified: boolean
  can_apply: boolean
  reason: string | null
}

export interface ThemeUpdateStatus {
  mode: 'manual' | 'auto'
  state: {
    last_attempt_at: string | null
    last_success_at: string | null
    run_id: string | null
    trigger: string | null
    status: string
    catalog_revision: string | null
    results: { slug: string; status: 'updated' | 'skipped' | 'failed'; code: string | null }[]
  }
  candidates: ThemeUpdateCandidate[]
}

export async function getThemeUpdates(): Promise<ThemeUpdateStatus> {
  return (await client.get<ApiEnvelope<ThemeUpdateStatus>>('/themes/updates')).data.data
}

export async function searchThemeUpdates(): Promise<ThemeUpdateStatus> {
  return (await client.post<ApiEnvelope<ThemeUpdateStatus>>('/themes/updates/search', {})).data.data
}

export async function applyThemeUpdates(targets: ThemeUpdateTarget[]): Promise<ThemeUpdateStatus> {
  return (await client.post<ApiEnvelope<ThemeUpdateStatus>>('/themes/updates/apply', { targets }))
    .data.data
}

export async function applyThemeUpdate(
  target: ThemeUpdateTarget,
  overwrite: boolean,
): Promise<ThemeUpdateStatus> {
  const { slug, ...pin } = target
  return (
    await client.post<ApiEnvelope<ThemeUpdateStatus>>(
      `/themes/updates/${encodeURIComponent(slug)}/apply`,
      {
        ...pin,
        overwrite_local_changes: overwrite,
      },
    )
  ).data.data
}
