export interface User {
  id: string
  name: string
  email: string
  locale: string
  oauth_provider: string | null
  last_visited_page_id?: string | null
  role: 'superadmin' | 'owner' | 'employee'
  account_owner_id: string | null
  is_active: boolean
  global_legal_capabilities: {
    create: boolean
    edit: boolean
    delete: boolean
  }
  global_infrastructure_capabilities: { edit: boolean }
  global_instance_wide_legals_capabilities: { edit: boolean }
  global_theme_capabilities: { install: boolean; uninstall: boolean }
  authentication_methods: {
    password: boolean
    totp: boolean
    passkeys: boolean
  }
  permissions: { create_page: boolean }
  navigation: {
    pages: boolean
    legal: boolean
    infrastructure: boolean
    account_management: boolean
    sharing: boolean
  }
  link_import_available: boolean
}

export interface SocialLink {
  platform: string
  url: string
}

export interface SupportLink {
  platform: string
  url: string
}

export interface ThemeConfig {
  background?: 'gradient' | 'profile_pic' | 'custom'
  gradient?: string
  custom_gradient?: string | null
  font?: FontConfig | null
  avatar?: AvatarConfig | null
  link_button?: LinkButtonConfig | null
  qr_code?: 'toggle' | 'always' | 'hide'
  accent_color?: string | null
  accent_color_active?: boolean
  computed_accent_color?: string
}

export interface FontConfig {
  custom?: boolean
  head?: FontSelection
  body?: FontSelection
}

export interface FontSelection {
  family: string
  weight: number
}

export interface AvatarConfig {
  custom?: boolean
  'border-radius'?: string
  breakpoints?: AvatarBreakpoint[]
}

export interface AvatarBreakpoint {
  x: number
  'max-width': number
  'max-height': number
}

export interface LinkButtonConfig {
  shadow_custom?: boolean
  gap_x_custom?: boolean
  gap_y_custom?: boolean
  gap_x: number
  gap_y: number
  form: 'rect' | 'rounded'
  shadow_type: 'drop_right' | 'drop_left' | 'none' | 'plain' | 'inset' | 'lgbtq' | 'glossy'
  type: 'filled' | 'outlined'
  color_custom: boolean
  default_color: string | null
  text_color_custom: boolean
  default_text_color: string | null
  shadow_color_custom: boolean
  shadow_color: string | null
}

export interface Page {
  legal_warnings?: LegalWarning[]
  owner_user_id: string
  id: string
  slug: string
  title: string
  bio: string | null
  image_url: string | null
  background_url: string | null
  background_mime_type?: string | null
  theme: string
  theme_faulty: boolean
  theme_config: ThemeConfig | null
  custom_css: string | null
  social_links: SocialLink[] | null
  support_links: SupportLink[] | null
  seo_title: string | null
  seo_description: string | null
  og_image_url: string | null
  public_url: string
  is_published: boolean
  custom_domain: string | null
  forward_utms: boolean
  permissions: PagePermissions
  revisions: PageRevisions
  links?: Link[]
  legal_ids?: string[]
  image_asset_key?: string | null
  og_image_asset_key?: string | null
  background_asset_key?: string | null
}

export interface PageRevisions {
  profile: number
  design: number
  support: number
  links: number
  legal: number
}

export interface PagePermissions {
  profile: { read: boolean; write: boolean }
  design: { read: boolean; write: boolean }
  links: { read: boolean; write: boolean }
  support: { read: boolean; write: boolean }
  media: { read: boolean; write: boolean }
  analytics: { read: boolean }
  preview: boolean
  change_slug: boolean
  delete: boolean
}

export interface Link {
  id: string
  title: string
  url: string
  thumbnail_url: string | null
  thumbnail_position: 'left' | 'right' | 'none' | null
  thumbnail_type: 'rect' | 'round' | 'rounded' | null
  favicon_url: string | null
  favicon_position: string
  title_position: 'center' | 'top' | 'bottom'
  hide_title: boolean
  is_top: boolean
  custom_css: string | null
  design_presets: Record<string, unknown> | null
  sort_order: number
  is_visible: boolean
  schedule_start: string | null
  schedule_end: string | null
}

export interface DraftLink extends Omit<Link, 'id'> {
  id?: string
  client_key?: string
  favicon_key?: string | null
  thumbnail_asset_key?: string | null
}

export interface GradientPreset {
  value: string
  name: string
  css: string
}

export interface ThemeDefaultConfig {
  background?: 'gradient' | 'profile_pic' | 'custom'
  gradient?: string
  custom_gradient?: string | null
  accent_color?: string | null
  avatar?: {
    'border-radius': string
    breakpoints: AvatarBreakpoint[]
  }
  link_button?: Partial<
    Omit<
      LinkButtonConfig,
      | 'gap_x_custom'
      | 'gap_y_custom'
      | 'shadow_custom'
      | 'color_custom'
      | 'text_color_custom'
      | 'shadow_color_custom'
    >
  >
  font?: {
    head?: Partial<FontSelection>
    body?: Partial<FontSelection>
  }
  qr_code?: 'toggle' | 'always' | 'hide'
}

/** The theme's standard values as a patch; switches the manifest omits carry only `false`. */
export interface ThemeResetConfig extends Required<
  Pick<ThemeConfig, 'background' | 'gradient' | 'custom_gradient' | 'qr_code' | 'accent_color_active'>
> {
  accent_color?: string
  font: { custom: boolean; head?: FontSelection; body?: FontSelection }
  avatar: Required<AvatarConfig>
  link_button: Partial<LinkButtonConfig> &
    Required<
      Pick<
        LinkButtonConfig,
        | 'form'
        | 'type'
        | 'gap_x_custom'
        | 'gap_y_custom'
        | 'shadow_custom'
        | 'color_custom'
        | 'text_color_custom'
        | 'shadow_color_custom'
      >
    >
}

export interface ThemePreset {
  origin: 'official' | 'community' | 'local'
  locally_modified: boolean
  verified: boolean
  verification_status: 'unverified' | 'modified' | 'withdrawn' | 'verified'
  checked_at: string | null
  verification_historical: boolean
  available_theme_version: number | null
  slug: string
  name: string
  builtin: boolean
  contract_version: number
  theme_version: number
  madlink_min_version: string
  requires_alpine: boolean
  static_accent: 'light' | 'dark' | null
  author: string | null
  license: string | null
  repository_url: string | null
  link_type: 'link_button' | 'link_tile'
  avatar_customizable: boolean
  avatar_breakpoint_class?: string | null
  preview_gradient: string | null
  preview_thumbnail: boolean
  preview_image_url: string | null
  default_config: ThemeDefaultConfig
  readonly reset_config: ThemeResetConfig
}

export interface DailyEntry {
  date: string
  views: number
  clicks: number
}

export interface AnalyticsOverview {
  page_views: number
  link_clicks: number
  period: { from: string; to: string }
  daily: DailyEntry[]
}

export interface AnalyticsLink {
  link_id: string
  title: string
  url: string
  clicks: number
}

export interface AnalyticsReferrer {
  referrer: string | null
  count: number
}

export interface AnalyticsCountry {
  country: string | null
  count: number
}

export interface AnalyticsUtmParam {
  term: string | null
  count: number
}

export interface AnalyticsUtms {
  campaigns: AnalyticsUtmParam[]
  sources: AnalyticsUtmParam[]
  mediums: AnalyticsUtmParam[]
  terms: AnalyticsUtmParam[]
  contents: AnalyticsUtmParam[]
}

export interface ApiEnvelope<T> {
  data: T
  message: string
  errors: Record<string, string[]> | null
}

export type Section =
  | 'profile'
  | 'links'
  | 'theme'
  | 'support'
  | 'analytics'
  | 'legal'
  | 'legal-config'
  | 'legal-imprint'
  | 'legal-privacy'
  | 'legal-terms'
  | 'legal-cancellation'
  | 'legal-infrastructure'
  | 'global-settings'
  | 'user-settings'
  | 'api-tokens'
  | 'media'
  | 'account-management'
  | 'page-assignment'
  | 'employee'
  | 'invite'
  | 'invites'
  | 'all-invites'
  | 'security-audit'
  | 'about-and-licenses'

export type PagePreviewMode = 'mobile' | 'full'

export type PagePreviewDeviceCategory = 'phone' | 'tablet' | 'foldable' | 'smart_display'

export type PagePreviewDeviceId =
  | 'iphone-se'
  | 'iphone-xr'
  | 'iphone-12-pro'
  | 'iphone-14-pro-max'
  | 'pixel-7'
  | 'samsung-galaxy-s8-plus'
  | 'samsung-galaxy-s20-ultra'
  | 'samsung-galaxy-a51-71'
  | 'ipad-mini'
  | 'ipad-air'
  | 'ipad-pro'
  | 'surface-pro-7'
  | 'surface-duo'
  | 'galaxy-z-fold-5'
  | 'asus-zenbook-fold'
  | 'nest-hub'
  | 'nest-hub-max'

export interface PagePreviewDevice {
  id: PagePreviewDeviceId
  name: string
  category: PagePreviewDeviceCategory
  width: number
  height: number
}

export type LegalType = 'imprint' | 'privacy_policy' | 'terms_of_service' | 'cancellation_policy'

export type InstanceLegalType = Extract<LegalType, 'imprint' | 'privacy_policy'>

export interface PrivacyConfig {
  company?: string | null
  address?: string | null
  email?: string | null
  dsb_status?: 'appointed' | 'not_appointed'
  dsb_contact?: string | null
  additional_processing?: string | null
}

export interface LegalWarning {
  code: string
  params: { field?: string; provider?: string; category?: string }
}

export interface Legal {
  infrastructure_review?: {
    required: boolean
    revision: number
    reviewed_revision: number | null
    changed_at: string | null
  }
  id: string
  type: LegalType
  canonical_path: string
  is_external: boolean
  is_active: boolean
  instance_wide: boolean
  name: string
  permissions: {
    update: boolean
    delete: boolean
  }
  assigned_pages?: Array<{
    id: string
    slug: string
    title: string
  }>
  other_assigned_pages_count?: number
  company: string | null
  contact_persons: string | null
  address: string | null
  email: string | null
  phone: string | null
  vat_id: string | null
  operator_type?: 'natural_person' | 'legal_entity' | null
  register_required?: boolean | null
  supervision_required?: boolean | null
  regulated_profession?: boolean | null
  legal_form?: string | null
  representative?: string | null
  register_type?: string | null
  register_court?: string | null
  register_number?: string | null
  supervisory_authority?: string | null
  professional_chamber?: string | null
  professional_title?: string | null
  professional_country?: string | null
  professional_rules?: string | null
  professional_rules_url?: string | null
  completeness?: { enabled: boolean; complete: boolean; warnings: LegalWarning[] }
  additional_info: string | null
  dispute_resolution_participating: boolean
  dispute_resolution_name: string | null
  dispute_resolution_address: string | null
  dispute_resolution_url: string | null
  external_url: string | null
  privacy_config: PrivacyConfig | null
  content_markdown: string | null
  content_html: string | null
  created_at: string | null
  updated_at: string | null
}

export interface ScrapeResult {
  title: string
  url: string
  thumbnail_url: string | null
}

export interface ScrapedProfile {
  name: string | null
  description: string | null
  picture_url: string | null
  seo_title: string | null
  seo_description: string | null
  social_links: SocialLink[]
}

export interface FullScrapeResult {
  profile: ScrapedProfile
  links: ScrapeResult[]
}

export interface ImportLink {
  title: string
  url: string
}
