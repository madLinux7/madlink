import { computed, type ComputedRef, type WritableComputedRef } from 'vue'
import { usePageDraftStore } from '@/stores/pageDraft'
import { useThemeStore } from '@/stores/theme'
import { THEME_FONTS, type ThemeFontCategory, type ThemeFontKey } from '@/utils/fonts'
import { themeDefaults, fontSelection } from '@/utils/themeConfig'
import type { FontSelection } from '@/types'

export interface ThemeFontOption {
  value: ThemeFontKey
  family: string
  category: ThemeFontCategory
}

export interface ThemeFontGroup {
  label: string
  options: ThemeFontOption[]
}

export interface ThemeFontSelection {
  head: WritableComputedRef<string>
  body: WritableComputedRef<string>
  headWeight: WritableComputedRef<number>
  bodyWeight: WritableComputedRef<number>
  headWeightDisabled: ComputedRef<boolean>
  bodyWeightDisabled: ComputedRef<boolean>
  useCustomFonts: WritableComputedRef<boolean>
  headLabel: ComputedRef<string>
  bodyLabel: ComputedRef<string>
  fontGroups: ThemeFontGroup[]
}

function asThemeFontKey(value: string): ThemeFontKey | null {
  return value in THEME_FONTS ? (value as ThemeFontKey) : null
}

export function useThemeFontConfig(): ThemeFontSelection {
  const pageStore = usePageDraftStore()
  const themeStore = useThemeStore()

  const fontOptions = Object.entries(THEME_FONTS).map(([value, font]) => ({
    value: value as ThemeFontKey,
    family: font.family,
    category: font.category,
  }))

  const fontGroups: ThemeFontGroup[] = [
    { label: 'Sans Serif', options: fontOptions.filter((font) => font.category === 'sans') },
    { label: 'Serif', options: fontOptions.filter((font) => font.category === 'serif') },
    { label: 'Mono', options: fontOptions.filter((font) => font.category === 'mono') },
  ]

  const activeThemeDefaults = computed(() => {
    const themeList = Array.isArray(themeStore.themes) ? themeStore.themes : []
    const activeTheme = themeList.find((theme) => theme?.slug === pageStore.page?.theme)
    return themeDefaults(activeTheme?.default_config).font
  })

  const currentSelection = fontSelection

  function updateFontConfig(
    update: Partial<{ custom: boolean; head: FontSelection; body: FontSelection }>,
  ): void {
    const current = pageStore.page?.theme_config?.font ?? {}
    const defaults = activeThemeDefaults.value

    pageStore.patchPage(
      {
        theme_config: {
          ...(pageStore.page?.theme_config ?? {}),
          font: {
            ...current,
            ...(update.custom === true
              ? {
                  head: currentSelection(current.head, defaults.head),
                  body: currentSelection(current.body, defaults.body),
                }
              : {}),
            ...update,
          },
        },
      },
      'immediate',
    )
  }

  const useCustomFonts = computed({
    get: () => pageStore.page?.theme_config?.font?.custom ?? false,
    set: (value: boolean) => updateFontConfig({ custom: value }),
  })

  const headFont = computed({
    get: () =>
      currentSelection(pageStore.page?.theme_config?.font?.head, activeThemeDefaults.value.head)
        .family,
    set: (value: string) => {
      updateFontConfig({
        head: {
          ...currentSelection(
            pageStore.page?.theme_config?.font?.head,
            activeThemeDefaults.value.head,
          ),
          family: value,
        },
      })
    },
  })

  const bodyFont = computed({
    get: () =>
      currentSelection(pageStore.page?.theme_config?.font?.body, activeThemeDefaults.value.body)
        .family,
    set: (value: string) => {
      updateFontConfig({
        body: {
          ...currentSelection(
            pageStore.page?.theme_config?.font?.body,
            activeThemeDefaults.value.body,
          ),
          family: value,
        },
      })
    },
  })

  const headWeight = computed({
    get: () =>
      currentSelection(pageStore.page?.theme_config?.font?.head, activeThemeDefaults.value.head)
        .weight,
    set: (weight: number) => {
      updateFontConfig({
        head: {
          ...currentSelection(
            pageStore.page?.theme_config?.font?.head,
            activeThemeDefaults.value.head,
          ),
          weight,
        },
      })
    },
  })

  const bodyWeight = computed({
    get: () =>
      currentSelection(pageStore.page?.theme_config?.font?.body, activeThemeDefaults.value.body)
        .weight,
    set: (weight: number) => {
      updateFontConfig({
        body: {
          ...currentSelection(
            pageStore.page?.theme_config?.font?.body,
            activeThemeDefaults.value.body,
          ),
          weight,
        },
      })
    },
  })

  const fontLabelByKey = new Map(fontOptions.map((font) => [font.value, font.family]))

  const headFontLabel = computed(() => {
    const key = asThemeFontKey(headFont.value)
    return key ? (fontLabelByKey.get(key) ?? 'Select font') : 'Select font'
  })

  const bodyFontLabel = computed(() => {
    const key = asThemeFontKey(bodyFont.value)
    return key ? (fontLabelByKey.get(key) ?? 'Select font') : 'Select font'
  })

  return {
    head: headFont,
    body: bodyFont,
    headWeight,
    bodyWeight,
    headWeightDisabled: computed(() => {
      const key = asThemeFontKey(headFont.value)
      return key !== null && THEME_FONTS[key].fixedWeight !== null
    }),
    bodyWeightDisabled: computed(() => {
      const key = asThemeFontKey(bodyFont.value)
      return key !== null && THEME_FONTS[key].fixedWeight !== null
    }),
    useCustomFonts,
    headLabel: headFontLabel,
    bodyLabel: bodyFontLabel,
    fontGroups,
  }
}
