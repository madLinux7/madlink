import type {
  AvatarBreakpoint,
  FontSelection,
  ThemeConfig,
  ThemeDefaultConfig,
  ThemeResetConfig,
  LinkButtonConfig,
} from '@/types'

export const BUTTON_CUSTOM_FIELDS = {
  gap_x_custom: 'gap_x',
  gap_y_custom: 'gap_y',
  shadow_custom: 'shadow_type',
  color_custom: 'default_color',
  text_color_custom: 'default_text_color',
  shadow_color_custom: 'shadow_color',
} as const

export const CORE_BUTTON: LinkButtonConfig = {
  gap_x: 0,
  gap_y: 14,
  form: 'rounded',
  shadow_type: 'drop_right',
  type: 'filled',
  default_color: null,
  default_text_color: null,
  shadow_color: null,
  gap_x_custom: false,
  gap_y_custom: false,
  shadow_custom: false,
  color_custom: false,
  text_color_custom: false,
  shadow_color_custom: false,
}
const CORE_FONT = { head: { family: 'geist', weight: 700 }, body: { family: 'geist', weight: 500 } }

export function fontSelection(
  value: Partial<FontSelection> | undefined,
  fallback: FontSelection,
): FontSelection {
  return { ...fallback, ...value }
}

export function themeDefaults(defaults?: ThemeDefaultConfig) {
  return {
    font: {
      head: fontSelection(defaults?.font?.head, CORE_FONT.head),
      body: fontSelection(defaults?.font?.body, CORE_FONT.body),
    },
    avatar: { 'border-radius': '50%', breakpoints: [], ...defaults?.avatar },
    link_button: { ...CORE_BUTTON, ...defaults?.link_button },
  }
}

export interface ResolvedThemeConfig {
  font: { head: FontSelection; body: FontSelection }
  avatar: { 'border-radius': string; breakpoints: AvatarBreakpoint[] }
  link_button: Omit<LinkButtonConfig, keyof typeof BUTTON_CUSTOM_FIELDS>
}

export function resolveThemeConfig(
  saved: ThemeConfig | null | undefined,
  defaults?: ThemeDefaultConfig,
): ResolvedThemeConfig {
  const base = themeDefaults(defaults)
  const font = saved?.font?.custom ? saved.font : undefined
  const avatar = saved?.avatar?.custom ? saved.avatar : undefined
  const button = { ...base.link_button, ...saved?.link_button }
  for (const [flag, field] of Object.entries(BUTTON_CUSTOM_FIELDS)) {
    if (!saved?.link_button?.[flag as keyof typeof BUTTON_CUSTOM_FIELDS]) {
      Object.assign(button, { [field]: base.link_button[field] })
    }
  }
  for (const flag of Object.keys(BUTTON_CUSTOM_FIELDS))
    delete button[flag as keyof typeof BUTTON_CUSTOM_FIELDS]
  return {
    font: {
      head: fontSelection(font?.head, base.font.head),
      body: fontSelection(font?.body, base.font.body),
    },
    avatar: {
      'border-radius': avatar?.['border-radius'] ?? base.avatar['border-radius'],
      breakpoints: avatar?.breakpoints ?? base.avatar.breakpoints,
    },
    link_button: button,
  }
}

export function resetThemeConfig(
  saved: ThemeConfig | null | undefined,
  template: ThemeResetConfig,
): ThemeConfig {
  const button = {
    ...saved?.link_button,
    form: template.link_button.form,
    type: template.link_button.type,
  }
  for (const flag of Object.keys(BUTTON_CUSTOM_FIELDS)) Object.assign(button, { [flag]: false })
  return {
    ...saved,
    ...template,
    font: { ...saved?.font, custom: false },
    avatar: { ...saved?.avatar, custom: false },
    link_button: button as LinkButtonConfig,
  }
}
