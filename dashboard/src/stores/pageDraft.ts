import { releaseMediaReservation, renewMediaReservation } from '@/api/media'
import { quotaErrorMessage } from '@/api/quotaError'
import { computed, ref, watch } from 'vue'
import { defineStore } from 'pinia'
import { i18n } from '@/i18n'
import { savePageContent, type PageContentPayload, type PreviewRenderPayload } from '@/api/page'
import {
  buildPreviewLinkDelta,
  serializeDraftLink,
  type PersistableDraftLink,
} from '@/api/pageDraftPayload'
import type { DraftLink, Link, Page, PageRevisions, SocialLink, ThemeConfig } from '@/types'
import { usePageStore } from './page'
import { useLinksStore } from './links'
import { useLegalStore } from './legal'
import { useSaveStore } from './save'
import { useThemeStore } from './theme'
import { resolveThemeConfig, resetThemeConfig } from '@/utils/themeConfig'
import { resolveThemeFontSelection } from '@/utils/fonts'
import { SUPPORT_PLATFORM_NAMES } from '@/utils/platforms'

type DraftDomain = keyof PageRevisions
type Conflict = { domains: DraftDomain[]; revisions: PageRevisions }
type DraftBaseline = Omit<Page, 'links'> & { links: DraftLink[]; legal_ids: string[] }
type PreviewReconciliation = 'debounced' | 'immediate' | 'none'

export const PAGE_CSS = 'page'

const PROFILE_FIELDS = [
  'title',
  'bio',
  'social_links',
  'seo_title',
  'seo_description',
  'is_published',
  'image_asset_key',
  'og_image_asset_key',
] as const
const DESIGN_FIELDS = ['theme', 'theme_config', 'custom_css', 'background_asset_key'] as const
// The share image is invisible inside the preview frame.
const PREVIEW_PROFILE_FIELDS = PROFILE_FIELDS.filter((field) => field !== 'og_image_asset_key')
// Every key here, null included, changes a media slot and needs media write; one would reject the whole save.
const MEDIA_SLOT_FIELDS: readonly string[] = ['image_asset_key', 'background_asset_key']

type OgImageSelection = { url: string; key: string | undefined }
/** SEO card state; parked values are restored when the user switches back before saving. */
interface SeoEditorState {
  custom: boolean
  useProfileImage: boolean
  parkedText: Pick<Page, 'seo_title' | 'seo_description'> | null
  parkedOgImage: OgImageSelection | null
}

function deriveSeoEditor(value: Page | null): SeoEditorState {
  return {
    custom: Boolean(value?.seo_title || value?.seo_description || value?.og_image_url),
    useProfileImage: !value?.og_image_url,
    parkedText: null,
    parkedOgImage: null,
  }
}

const SOCIAL_HTTP_URL_PATTERN =
  /^https?:\/\/(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}(?::[0-9]{1,5})?(?:[/?#][^\s]*)?$/i
const SOCIAL_PLATFORM_HOSTS: Record<string, string[]> = {
  facebook: ['facebook.com'],
  twitter: ['twitter.com', 'x.com'],
  instagram: ['instagram.com'],
  tiktok: ['tiktok.com'],
  snapchat: ['snapchat.com'],
  spotify: ['spotify.com'],
  tidal: ['tidal.com'],
  deezer: ['deezer.com'],
  applemusic: ['music.apple.com'],
  amazonmusic: ['music.amazon.com'],
  pandora: ['pandora.com'],
  youtube: ['youtube.com', 'youtu.be'],
  twitch: ['twitch.tv'],
  linkedin: ['linkedin.com', 'linked.in'],
  github: ['github.com'],
}

function isValidSocialUrl(platform: string, value: string): boolean {
  if (!SOCIAL_HTTP_URL_PATTERN.test(value)) return false
  if (platform === 'website') return true

  const host = new URL(value).hostname.toLowerCase()
  return (
    SOCIAL_PLATFORM_HOSTS[platform]?.some(
      (allowedHost) => host === allowedHost || host.endsWith(`.${allowedHost}`),
    ) ?? false
  )
}

function clone<T>(value: T): T {
  if (value === undefined) return value

  return JSON.parse(JSON.stringify(value)) as T
}

function same(left: unknown, right: unknown): boolean {
  return JSON.stringify(left) === JSON.stringify(right)
}

function pick(
  page: Omit<Page, 'links'>,
  fields: readonly (keyof Omit<Page, 'links'>)[],
): Partial<Page> {
  return Object.fromEntries(fields.map((field) => [field, clone(page[field])])) as Partial<Page>
}

function createUlid(): string {
  const alphabet = '0123456789ABCDEFGHJKMNPQRSTVWXYZ'
  let value = Date.now()
  let time = ''
  for (let index = 0; index < 10; index += 1) {
    time = alphabet[value % 32] + time
    value = Math.floor(value / 32)
  }

  const bytes = crypto.getRandomValues(new Uint8Array(16))
  return time + Array.from(bytes.slice(0, 16), (byte) => alphabet[byte % 32]).join('')
}

function apiLinks(links: DraftLink[]): PersistableDraftLink[] {
  return links.map(serializeDraftLink)
}

function withoutThumbnailKeys(links: DraftLink[]): DraftLink[] {
  return links.map(({ thumbnail_asset_key: _thumbnailAssetKey, ...link }) => link)
}

function apiSocialLinks(page: Page): Page['social_links'] {
  return page.social_links ?? []
}

function apiSupportLinks(page: Page): Page['support_links'] {
  return page.support_links ?? []
}

function editableThemeConfig(config: ThemeConfig | null): ThemeConfig | null {
  if (!config) return config
  const {
    background,
    gradient,
    custom_gradient,
    font,
    avatar,
    link_button,
    qr_code,
    accent_color,
    accent_color_active,
  } = config

  return clone({
    background,
    gradient,
    custom_gradient,
    font,
    avatar,
    link_button,
    qr_code,
    accent_color,
    accent_color_active,
  })
}

export const usePageDraftStore = defineStore('pageDraft', () => {
  const baseline = ref<DraftBaseline | null>(null)
  const page = ref<Page | null>(null)
  const links = ref<DraftLink[]>([])
  const legalIds = ref<string[]>([])
  const pendingDeleteKeys = ref<string[]>([])
  const revision = ref(0)
  const themePreviewRequest = ref(0)
  const immediatePreviewRevision = ref<number | null>(null)
  const saving = ref(false)
  const seoEditor = ref<SeoEditorState>(deriveSeoEditor(null))
  const quotaError = ref('')
  const saveError = ref('')
  let saveGeneration = 0
  const conflict = ref<Conflict | null>(null)
  const errors = ref<Record<string, string>>({})
  const uploadCount = ref(0)
  const invalidCss = ref<string[]>([])
  // Keyed by the value itself: a rejected address stays wrong, and a corrected one is free at once.
  const rejectedSupport = ref(new Set<string>())
  const previewBridgeCount = ref(0)
  const themeStore = useThemeStore()

  const dirtyDomains = computed<DraftDomain[]>(() => {
    if (!baseline.value || !page.value) return []
    const result: DraftDomain[] = []
    if (
      !same(pick(page.value, PROFILE_FIELDS), pick(baseline.value, PROFILE_FIELDS)) ||
      page.value.image_url !== baseline.value.image_url
    )
      result.push('profile')
    if (
      !same(pick(page.value, DESIGN_FIELDS), pick(baseline.value, DESIGN_FIELDS)) ||
      page.value.background_url !== baseline.value.background_url
    )
      result.push('design')
    if (!same(page.value.support_links, baseline.value.support_links)) result.push('support')
    if (
      pendingDeleteKeys.value.length > 0 ||
      !same(links.value, baseline.value.links ?? []) ||
      page.value.forward_utms !== baseline.value.forward_utms
    )
      result.push('links')
    if (!same(legalIds.value, baseline.value.legal_ids ?? [])) result.push('legal')
    return result
  })
  const isDirty = computed(() => dirtyDomains.value.length > 0)

  const draftErrors = computed(() => {
    const next: Record<string, string> = {}
    if (page.value?.permissions.profile.write && !page.value.title?.trim())
      next['profile.title'] = 'A title is required.'
    page.value?.social_links?.forEach((link, index) => {
      const valid =
        link.platform === 'email'
          ? /^mailto:[^\s@]+@[^\s@]+\.[^\s@]+$/i.test(link.url)
          : isValidSocialUrl(link.platform, link.url)
      if (!valid) next[`social_links.${index}.url`] = i18n.global.t('profile.invalid_social_url')
    })
    const donationPlatforms = new Set(['kofi', 'paypal', 'patreon', 'buymeacoffee'])
    page.value?.support_links?.forEach((link, index) => {
      if (
        !link.url.trim() ||
        (donationPlatforms.has(link.platform) && !/^https?:\/\/\S+$/i.test(link.url))
      ) {
        next[`support_links.${index}.url`] = i18n.global.t('profile.invalid_support_value')
      } else if (rejectedSupport.value.has(supportKey(link))) {
        next[`support_links.${index}.url`] = i18n.global.t('profile.invalid_wallet_address', {
          platform: SUPPORT_PLATFORM_NAMES[link.platform] ?? link.platform,
        })
      }
    })
    if (uploadCount.value > 0) next.uploads = 'Wait for staged uploads to finish.'
    if (page.value?.theme_config?.background === 'custom' && !page.value.background_url) {
      next['design.background'] = 'A custom background image is required.'
    }
    links.value.forEach((link, index) => {
      if (!page.value?.permissions.links.write) return
      if (pendingDeleteKeys.value.includes(linkKey(link))) return
      const start = link.schedule_start ? Date.parse(link.schedule_start) : null
      const end = link.schedule_end ? Date.parse(link.schedule_end) : null
      if (start !== null && !Number.isFinite(start))
        next[`links.${index}.schedule_start`] = 'links.schedule_invalid_date'
      if (end !== null && !Number.isFinite(end))
        next[`links.${index}.schedule_end`] = 'links.schedule_invalid_date'
      if (
        start !== null &&
        end !== null &&
        Number.isFinite(start) &&
        Number.isFinite(end) &&
        start >= end
      )
        next[`links.${index}.schedule_end`] = 'links.schedule_invalid_interval'
      if (!link.title.trim()) next[`links.${index}.title`] = 'A title is required.'
      try {
        const parsed = new URL(link.url)
        if (
          ![
            'http:',
            'https:',
            'ftp:',
            'sftp:',
            'mailto:',
            'tel:',
            'sms:',
            'geo:',
            'bitcoin:',
            'monero:',
            'xmr:',
            'ethereum:',
            'solana:',
            'litecoin:',
            'dogecoin:',
            'web+cardano:',
            'tg:',
            'viber:',
            'whatsapp:',
            'signal:',
            'facetime:',
            'skype:',
            'zoom:',
            'slack:',
            'discord:',
            'steam:',
            'magnet:',
            'ipfs:',
            'ipns:',
          ].includes(parsed.protocol)
        )
          throw new Error()
      } catch {
        next[`links.${index}.url`] = 'Enter a valid URL.'
      }
    })
    return next
  })
  const isPreviewable = computed(() => Object.keys(draftErrors.value).length === 0)
  const isValid = computed(() => {
    const next = { ...draftErrors.value }
    if (invalidCss.value.includes(PAGE_CSS))
      next['design.custom_css'] = i18n.global.t('theme.global_css_invalid')
    links.value.forEach((link, index) => {
      const key = linkKey(link)
      if (invalidCss.value.includes(key) && !pendingDeleteKeys.value.includes(key))
        next[`links.${index}.custom_css`] = i18n.global.t('links.custom_css_invalid')
    })
    errors.value = next
    return Object.keys(next).length === 0
  })

  const preview = computed<PreviewRenderPayload | null>(() => {
    if (!baseline.value || !page.value) return null
    const currentLinks = activeLinks()
    const visibleLinks = currentLinks.filter((link) => link.is_visible)
    const canWriteMedia = page.value.permissions.media.write
    const linkDelta = buildPreviewLinkDelta(
      baseline.value.links,
      canWriteMedia ? currentLinks : withoutThumbnailKeys(currentLinks),
      baseline.value.revisions.links,
    )
    const activeTheme = themeStore.themes.find((theme) => theme.slug === page.value?.theme)
    const effective = resolveThemeConfig(page.value.theme_config, activeTheme?.default_config)
    const previewFonts = {
      head: resolveThemeFontSelection(effective.font.head, effective.font.head),
      body: resolveThemeFontSelection(effective.font.body, effective.font.body),
    }
    const pageDiff: Partial<Page> = {}
    for (const field of [...PREVIEW_PROFILE_FIELDS, ...DESIGN_FIELDS, 'support_links'] as const) {
      if (MEDIA_SLOT_FIELDS.includes(field) && !canWriteMedia) continue
      const profileField = (PROFILE_FIELDS as readonly string[]).includes(field)
      if (profileField && !page.value.permissions.profile.write && field !== 'image_asset_key')
        continue
      if (
        (DESIGN_FIELDS as readonly string[]).includes(field) &&
        !page.value.permissions.design.write &&
        field !== 'background_asset_key'
      )
        continue
      if (!same(page.value[field], baseline.value[field])) {
        Object.assign(pageDiff, {
          [field]:
            field === 'theme_config'
              ? editableThemeConfig(page.value.theme_config)
              : field === 'social_links'
                ? clone(apiSocialLinks(page.value))
                : field === 'support_links'
                  ? clone(apiSupportLinks(page.value))
                  : clone(page.value[field]),
        })
      }
    }
    return {
      revision: revision.value,
      ...(Object.keys(pageDiff).length ? { page: pageDiff } : {}),
      // The iframe fast patch owns its DOM list. Always send its visible links so
      // a toggle back to the saved state is applied without waiting for reconciliation.
      ...(page.value.permissions.links.read ? { links: clone(visibleLinks) } : {}),
      ...(linkDelta ? { link_delta: clone(linkDelta) } : {}),
      ...(dirtyDomains.value.includes('legal') ? { legal_ids: clone(legalIds.value) } : {}),
      ...(page.value.image_url !== baseline.value.image_url ||
      page.value.background_url !== baseline.value.background_url
        ? {
            fast_media: {
              image_url: page.value.image_url,
              background_url: page.value.background_url,
              background_mime_type: page.value.background_mime_type,
            },
          }
        : {}),
      ...(page.value.permissions.design.read
        ? {
            fast_theme: {
              fonts: previewFonts,
              avatar_border_radius: activeTheme?.avatar_customizable
                ? effective.avatar['border-radius']
                : null,
              ...(dirtyDomains.value.includes('design')
                ? {
                    gradient_css:
                      page.value.theme_config?.gradient === 'custom'
                        ? page.value.theme_config.custom_gradient
                        : (themeStore.gradients.find(
                            (gradient) => gradient.value === page.value?.theme_config?.gradient,
                          )?.css ?? null),
                  }
                : {}),
            },
          }
        : {}),
    }
  })

  function hydrate(
    value: Page,
    linkValues: DraftLink[] = value.links ?? [],
    assignedLegalIds: string[] = value.legal_ids ?? [],
    saved = false,
  ): void {
    // A save keeps the user's switch choice; loading, reloading or discarding re-derives it.
    const { custom, useProfileImage } = seoEditor.value
    seoEditor.value = saved
      ? { custom, useProfileImage: custom ? useProfileImage : true, parkedText: null, parkedOgImage: null }
      : deriveSeoEditor(value)
    const complete = clone({ ...value, links: linkValues, legal_ids: assignedLegalIds })
    baseline.value = complete
    page.value = clone(value)
    links.value = clone(linkValues)
    legalIds.value = clone(assignedLegalIds)
    pendingDeleteKeys.value = []
    useLegalStore().acceptPageAssignmentIds(assignedLegalIds)
    errors.value = {}
    invalidCss.value = []
    quotaError.value = ''
    saveError.value = ''
    conflict.value = null
    revision.value += 1
  }

  function setOgImage(image: OgImageSelection | null): void {
    if (!page.value || !baseline.value) return
    page.value = {
      ...page.value,
      og_image_url: image?.url ?? null,
      // An undefined key leaves the saved state untouched; null detaches a saved image.
      og_image_asset_key: image ? image.key : baseline.value.og_image_url ? null : undefined,
    }
  }

  function parkOgImage(): void {
    const url = page.value?.og_image_url
    if (!url) return
    seoEditor.value.parkedOgImage = { url, key: page.value?.og_image_asset_key ?? undefined }
    setOgImage(null)
  }

  function restoreOgImage(): void {
    const parked = seoEditor.value.parkedOgImage
    if (!parked) return
    seoEditor.value.parkedOgImage = null
    seoEditor.value.useProfileImage = false
    setOgImage(parked)
  }

  function setSeoCustom(custom: boolean): void {
    if (!page.value || custom === seoEditor.value.custom) return
    if (custom) {
      const parkedText = seoEditor.value.parkedText
      seoEditor.value.custom = true
      seoEditor.value.parkedText = null
      if (parkedText) patchPage(parkedText)
      if (!seoEditor.value.useProfileImage) restoreOgImage()
      return
    }
    seoEditor.value.parkedText = {
      seo_title: page.value.seo_title,
      seo_description: page.value.seo_description,
    }
    parkOgImage()
    seoEditor.value.custom = false
    patchPage({ seo_title: null, seo_description: null })
  }

  function setUseProfileImage(useProfileImage: boolean): void {
    seoEditor.value.useProfileImage = useProfileImage
    if (useProfileImage) parkOgImage()
    else restoreOgImage()
  }

  function selectOgImage(image: OgImageSelection): void {
    seoEditor.value.parkedOgImage = null
    setOgImage(image)
  }

  function removeOgImage(): void {
    seoEditor.value.parkedOgImage = null
    setOgImage(null)
  }

  function patchPage(
    patch: Partial<Page>,
    reconciliation: PreviewReconciliation = 'debounced',
  ): void {
    if (!page.value) return
    if ('custom_css' in patch && patch.custom_css !== page.value.custom_css)
      unmarkEditedCss([PAGE_CSS])
    page.value = {
      ...page.value,
      ...clone(patch),
      ...(patch.theme_config
        ? { theme_config: { ...(page.value.theme_config ?? {}), ...clone(patch.theme_config) } }
        : {}),
    }
    if (reconciliation === 'none') return
    revision.value += 1
    if (reconciliation === 'immediate') immediatePreviewRevision.value = revision.value
  }

  function requestThemePreview(): void {
    themePreviewRequest.value += 1
  }

  function resetTheme(theme: string): void {
    const selected = themeStore.themes.find((item) => item.slug === theme)
    if (!page.value || !selected) return
    page.value = {
      ...page.value,
      theme,
      theme_config: resetThemeConfig(page.value.theme_config, clone(selected.reset_config)),
    }
    revision.value += 1
  }

  function setLinks(value: DraftLink[]): void {
    unmarkEditedCss(
      value.flatMap((link) => {
        const previous = links.value.find((current) => linkKey(current) === linkKey(link))
        return previous && previous.custom_css !== link.custom_css ? [linkKey(link)] : []
      }),
    )
    links.value = clone(value).map((link) =>
      link.id || link.client_key ? link : { ...link, client_key: `draft-link-${createUlid()}` },
    )
    const keys = new Set(links.value.map(linkKey))
    pendingDeleteKeys.value = pendingDeleteKeys.value.filter((key) => keys.has(key))
    revision.value += 1
  }

  function addLink(value?: Partial<DraftLink>): DraftLink {
    const link: DraftLink = {
      client_key: `draft-link-${createUlid()}`,
      title: '',
      url: '',
      thumbnail_url: null,
      thumbnail_position: null,
      thumbnail_type: null,
      favicon_url: null,
      favicon_position: 'top-left',
      title_position: 'center',
      hide_title: false,
      is_top: false,
      custom_css: null,
      design_presets: null,
      sort_order: links.value.length,
      is_visible: true,
      schedule_start: null,
      schedule_end: null,
      ...value,
    }
    setLinks([...links.value, link])
    return link
  }

  function removeLink(key: string): void {
    setLinks(links.value.filter((link) => (link.id ?? link.client_key) !== key))
  }

  function stageLinkDeletion(keys: string[]): void {
    pendingDeleteKeys.value = [...new Set([...pendingDeleteKeys.value, ...keys])]
    revision.value += 1
  }

  function restoreLinkDeletion(keys: string[]): void {
    const restored = new Set(keys)
    pendingDeleteKeys.value = pendingDeleteKeys.value.filter((key) => !restored.has(key))
    revision.value += 1
  }

  /** Without a live preview no render can re-check edited CSS, so Save has to check it again. */
  function unmarkEditedCss(keys: string[]): void {
    if (previewBridgeCount.value > 0 || !keys.length) return
    invalidCss.value = invalidCss.value.filter((key) => !keys.includes(key))
  }

  function setInvalidCss(keys: string[]): void {
    if (!keys.length && !invalidCss.value.length) return
    invalidCss.value = [...new Set(keys)]
  }

  function supportKey(link: SocialLink): string {
    return `${link.platform} ${link.url}`
  }

  /** Marks the support entries that a 422 response names and reports whether there were any. */
  function markRejectedSupport(fields: string[], sent: SocialLink[] = []): boolean {
    const rejected = fields.flatMap((field) => {
      const link = sent[Number(/\bsupport_links\.(\d+)\.url$/.exec(field)?.[1])]
      return link ? [supportKey(link)] : []
    })
    if (rejected.length) rejectedSupport.value = new Set([...rejectedSupport.value, ...rejected])
    return rejected.length > 0
  }

  function setPreviewBridgeConnected(connected: boolean): void {
    previewBridgeCount.value += connected ? 1 : -1
  }

  function linkKey(link: DraftLink): string {
    return link.id ?? link.client_key ?? ''
  }

  function activeLinks(): DraftLink[] {
    const deleted = new Set(pendingDeleteKeys.value)
    return links.value.filter((link) => !deleted.has(linkKey(link)))
  }

  function setLegalIds(ids: string[]): void {
    legalIds.value = [...ids]
    revision.value += 1
    immediatePreviewRevision.value = revision.value
  }

  function clearCleanDraft(): void {
    if (isDirty.value) return
    baseline.value = null
    page.value = null
    links.value = []
    legalIds.value = []
    pendingDeleteKeys.value = []
    errors.value = {}
    invalidCss.value = []
    quotaError.value = ''
    saveError.value = ''
    conflict.value = null
    revision.value += 1
  }

  function clearConflict(): void {
    conflict.value = null
  }

  function beginUpload(): void {
    uploadCount.value += 1
  }
  function endUpload(): void {
    uploadCount.value = Math.max(0, uploadCount.value - 1)
    if (uploadCount.value === 0) revision.value += 1
  }

  function discard(): void {
    if (baseline.value) {
      const { links: savedLinks, ...savedPage } = baseline.value
      usePageStore().acceptSavedPage(savedPage as Page)
      useLinksStore().acceptSavedLinks(savedLinks.filter((link) => Boolean(link.id)) as Link[])
      hydrate(savedPage as Page, savedLinks, baseline.value.legal_ids)
      immediatePreviewRevision.value = revision.value
    }
  }

  function payload(force = false, domains = dirtyDomains.value): PageContentPayload {
    if (!baseline.value || !page.value) throw new Error('Page draft is not hydrated.')
    const data: PageContentPayload = {
      revisions: clone(baseline.value.revisions),
      ...(force ? { force: true } : {}),
    }
    const canWriteMedia = page.value.permissions.media.write
    const writableFields = (fields: readonly (keyof Omit<Page, 'links'>)[]) =>
      canWriteMedia ? fields : fields.filter((field) => !MEDIA_SLOT_FIELDS.includes(field))
    if (domains.includes('profile') && page.value.permissions.profile.write) {
      data.profile = {
        ...pick(page.value, writableFields(PROFILE_FIELDS)),
        social_links: clone(apiSocialLinks(page.value)),
      }
    }

    if (domains.includes('profile') && !page.value.permissions.profile.write && canWriteMedia)
      data.profile = { image_asset_key: page.value.image_asset_key ?? null }

    if (domains.includes('design') && page.value.permissions.design.write) {
      data.design = pick(page.value, writableFields(DESIGN_FIELDS))
      data.design.theme_config = editableThemeConfig(page.value.theme_config)
    }

    if (domains.includes('design') && !page.value.permissions.design.write && canWriteMedia)
      data.design = { background_asset_key: page.value.background_asset_key ?? null }

    if (domains.includes('support'))
      data.support = { support_links: clone(apiSupportLinks(page.value)) }
    if (domains.includes('links') && page.value.permissions.links.write) {
      const items = canWriteMedia ? activeLinks() : withoutThumbnailKeys(activeLinks())
      data.links = { forward_utms: page.value.forward_utms, items: clone(apiLinks(items)) }
    } else if (domains.includes('links') && canWriteMedia) {
      data.links = {
        items: activeLinks()
          .filter(
            (link) =>
              !same(
                link.thumbnail_asset_key,
                baseline.value?.links.find((saved) => saved.id === link.id)?.thumbnail_asset_key,
              ),
          )
          .map((link) => ({
            id: link.id,
            thumbnail_asset_key: link.thumbnail_asset_key ?? null,
          })),
      }
    }
    if (domains.includes('legal')) data.legal = { ids: clone(legalIds.value) }
    return data
  }

  async function save(options?: { force?: boolean; domains?: DraftDomain[] }): Promise<void> {
    if (!page.value || !isDirty.value) return
    if (!isValid.value) throw new Error('Resolve draft validation errors before saving.')
    const sentPayload = payload(options?.force, options?.domains)
    const requestGeneration = ++saveGeneration
    const savedBaseline = baseline.value
    const savedPageId = page.value.id
    const isCurrentDraft = () =>
      requestGeneration === saveGeneration &&
      baseline.value === savedBaseline &&
      page.value?.id === savedPageId
    saving.value = true
    quotaError.value = ''
    saveError.value = ''
    conflict.value = null
    try {
      const updated = await savePageContent(page.value.slug, sentPayload, createUlid())
      if (!isCurrentDraft()) throw new Error('Page draft changed while saving.')
      const canonicalLinks = updated.links ?? []

      usePageStore().acceptSavedPage(updated)
      useLinksStore().acceptSavedLinks(canonicalLinks)
      hydrate(updated, canonicalLinks, updated.legal_ids ?? legalIds.value, true)
    } catch (error: unknown) {
      if (!isCurrentDraft()) throw error
      quotaError.value = quotaErrorMessage(error) ?? ''
      const response = (
        error as {
          response?: {
            status?: number
            data?: {
              errors?: {
                'design.theme'?: unknown
                conflicting_domains?: DraftDomain[]
                revisions?: PageRevisions
              } & Record<string, unknown>
            }
          }
        }
      ).response
      const themeErrors = response?.data?.errors?.['design.theme']
      if (response?.status === 422 && response.data?.errors) {
        markRejectedSupport(
          Object.keys(response.data.errors),
          sentPayload.support?.support_links ?? undefined,
        )
        setInvalidCss(
          Object.keys(response.data.errors).flatMap((field) => {
            if (field === 'design.custom_css') return [PAGE_CSS]
            const index = /^links\.items\.(\d+)\.custom_css$/.exec(field)?.[1]
            const link = index === undefined ? undefined : sentPayload.links?.items?.[Number(index)]
            const key = link && (link.id ?? ('client_key' in link ? link.client_key : undefined))
            return key ? [key] : []
          }),
        )
      }
      if (response?.status === 422 && Array.isArray(themeErrors)) {
        saveError.value =
          themeErrors.find(
            (message): message is string => typeof message === 'string' && Boolean(message.trim()),
          ) ?? ''
      }
      if (
        response?.status === 409 &&
        response.data?.errors?.conflicting_domains &&
        response.data.errors.revisions
      ) {
        conflict.value = {
          domains: response.data.errors.conflicting_domains,
          revisions: response.data.errors.revisions,
        }
      }

      throw error
    } finally {
      if (requestGeneration === saveGeneration) saving.value = false
    }
  }

  const mediaReservations = new Map<string, { slug: string; key: string }>()
  let renewalTimer: ReturnType<typeof setInterval> | null = null
  function trackMediaReservation(slug: string, key: string): void {
    mediaReservations.set(key, { slug, key })
    if (!renewalTimer)
      renewalTimer = setInterval(
        () => {
          for (const asset of mediaReservations.values()) {
            void renewMediaReservation(asset.slug, asset.key).catch(() => {})
          }
        },
        10 * 60 * 1000,
      )
  }
  watch(
    () => [
      page.value?.image_asset_key,
      page.value?.og_image_asset_key,
      page.value?.background_asset_key,
      ...links.value.map((link) => link.thumbnail_asset_key),
      seoEditor.value.parkedOgImage?.key,
    ],
    (keys) => {
      for (const [key, asset] of mediaReservations) {
        if (keys.includes(key)) continue
        mediaReservations.delete(key)
        void releaseMediaReservation(asset.slug, key).catch(() => {})
      }
      if (!mediaReservations.size && renewalTimer) {
        clearInterval(renewalTimer)
        renewalTimer = null
      }
    },
    { flush: 'post' },
  )

  watch(isDirty, (dirty) => {
    const saveStore = useSaveStore()
    if (dirty) saveStore.markDirty(() => save(), discard)
    else saveStore.clearDirty()
  })

  return {
    trackMediaReservation,
    seoEditor,
    setSeoCustom,
    setUseProfileImage,
    selectOgImage,
    removeOgImage,
    baseline,
    page,
    links,
    legalIds,
    pendingDeleteKeys,
    revision,
    themePreviewRequest,
    immediatePreviewRevision,
    preview,
    saving,
    quotaError,
    saveError,
    conflict,
    errors,
    uploadCount,
    invalidCss,
    isPreviewable,
    isValid,
    dirtyDomains,
    isDirty,
    hydrate,
    patchPage,
    requestThemePreview,
    resetTheme,
    setLinks,
    addLink,
    removeLink,
    stageLinkDeletion,
    restoreLinkDeletion,
    setLegalIds,
    clearConflict,
    clearCleanDraft,
    beginUpload,
    endUpload,
    setInvalidCss,
    markRejectedSupport,
    setPreviewBridgeConnected,
    save,
    discard,
  }
})
