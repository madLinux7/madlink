import type { FontSelection } from '@/types'

export type ThemeFontCategory = 'sans' | 'serif' | 'mono'

export const THEME_FONTS = {
  geist: {
    family: 'Geist',
    file: 'GeistVF.woff2',
    category: 'sans',
    fixedWeight: null,
    style: 'normal',
  },
  inter: {
    family: 'Inter',
    file: 'InterVF.woff2',
    category: 'sans',
    fixedWeight: null,
    style: 'normal',
  },
  archivo: {
    family: 'Archivo',
    file: 'ArchivoVF.woff2',
    category: 'sans',
    fixedWeight: null,
    style: 'normal',
  },
  dmSans: {
    family: 'DM Sans',
    file: 'DMSansVF.woff2',
    category: 'sans',
    fixedWeight: null,
    style: 'normal',
  },
  saria: {
    family: 'Saria',
    file: 'SariaVF.woff2',
    category: 'sans',
    fixedWeight: null,
    style: 'normal',
  },
  cause: {
    family: 'Cause',
    file: 'CauseVF.woff2',
    category: 'sans',
    fixedWeight: null,
    style: 'normal',
  },
  googleSansFlex: {
    family: 'Google Sans Flex',
    file: 'GoogleSansFlexVF.woff2',
    category: 'sans',
    fixedWeight: null,
    style: 'normal',
  },
  roboto: {
    family: 'Roboto',
    file: 'RobotoVF.woff2',
    category: 'sans',
    fixedWeight: null,
    style: 'normal',
  },
  quanticoRegular: {
    family: 'Quantico Regular',
    file: 'Quantico/Quantico-Regular.woff2',
    category: 'sans',
    fixedWeight: 400,
    style: 'normal',
  },
  quanticoBold: {
    family: 'Quantico Bold',
    file: 'Quantico/Quantico-Bold.woff2',
    category: 'sans',
    fixedWeight: 700,
    style: 'normal',
  },
  quanticoItalic: {
    family: 'Quantico Italic',
    file: 'Quantico/Quantico-Italic.woff2',
    category: 'sans',
    fixedWeight: 400,
    style: 'italic',
  },
  quanticoBoldItalic: {
    family: 'Quantico Bold Italic',
    file: 'Quantico/Quantico-BoldItalic.woff2',
    category: 'sans',
    fixedWeight: 700,
    style: 'italic',
  },
  abel: {
    family: 'Abel',
    file: 'Abel/Abel-Regular.woff2',
    category: 'sans',
    fixedWeight: 400,
    style: 'normal',
  },
  habibi: {
    family: 'Habibi',
    file: 'Habibi.woff2',
    category: 'serif',
    fixedWeight: 400,
    style: 'normal',
  },
  domine: {
    family: 'Domine',
    file: 'DomineVF.woff2',
    category: 'serif',
    fixedWeight: null,
    style: 'normal',
  },
  merriweather: {
    family: 'Merriweather',
    file: 'MerriweatherVF,wght.woff2',
    category: 'serif',
    fixedWeight: null,
    style: 'normal',
  },
  playfairDisplay: {
    family: 'Playfair Display',
    file: 'PlayfairDisplayVF.woff2',
    category: 'serif',
    fixedWeight: null,
    style: 'normal',
  },
  cormorantGaramond: {
    family: 'Cormorant Garamond',
    file: 'CormorantGaramondVF.woff2',
    category: 'serif',
    fixedWeight: null,
    style: 'normal',
  },
  cascadiaMono: {
    family: 'Cascadia Mono',
    file: 'CascadiaMonoVF.woff2',
    category: 'mono',
    fixedWeight: null,
    style: 'normal',
  },
  geistMono: {
    family: 'Geist Mono',
    file: 'GeistMonoVF.woff2',
    category: 'mono',
    fixedWeight: null,
    style: 'normal',
  },
  jetBrainsMono: {
    family: 'JetBrains Mono',
    file: 'JetBrainsMonoVF.woff2',
    category: 'mono',
    fixedWeight: null,
    style: 'normal',
  },
} as const

export type ThemeFontKey = keyof typeof THEME_FONTS

export interface ResolvedThemeFont {
  key: ThemeFontKey
  family: string
  file: string
  weight: number
  fixedWeight: number | null
  style: 'normal' | 'italic'
}

function isThemeFontKey(value: string): value is ThemeFontKey {
  return value in THEME_FONTS
}

export function resolveThemeFontSelection(
  value: FontSelection | undefined,
  fallback: FontSelection,
): ResolvedThemeFont {
  const selection = value ?? fallback
  const key = isThemeFontKey(selection.family)
    ? selection.family
    : isThemeFontKey(fallback.family)
      ? fallback.family
      : 'geist'

  return {
    key,
    ...THEME_FONTS[key],
    weight: THEME_FONTS[key].fixedWeight ?? selection.weight,
  }
}

export function registerThemeFontFaces(): void {
  if (document.getElementById('theme-font-picker-faces')) return

  const stylesheet = document.createElement('style')
  stylesheet.id = 'theme-font-picker-faces'
  stylesheet.textContent = Object.values(THEME_FONTS)
    .map(
      (font) => `
    @font-face {
      font-family: '${font.family}';
      src: url('/fonts/${font.file}') format('woff2');
      font-weight: ${font.fixedWeight ?? '100 900'};
      font-style: ${font.style};
      font-display: swap;
    }
  `,
    )
    .join('\n')
  document.head.append(stylesheet)
}
