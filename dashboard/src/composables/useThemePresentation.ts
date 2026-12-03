import { shallowRef, watch, onScopeDispose, type Ref } from 'vue'
import {
  getThemePresentation,
  type PresentationSelection,
  type ThemePresentation,
} from '@/api/themeMarketplace'

export function useThemePresentation(
  slug: () => string,
  selection: () => PresentationSelection,
  locale: Ref<string>,
  revision: () => unknown,
) {
  const presentation = shallowRef<ThemePresentation | null>(null)
  const loading = shallowRef(false)
  const unavailable = shallowRef(false)
  let generation = 0
  watch(
    [slug, selection, locale, revision],
    async () => {
      const request = ++generation
      presentation.value = null
      loading.value = true
      unavailable.value = false
      try {
        const data = await getThemePresentation(
          slug(),
          selection(),
          locale.value === 'de' ? 'de' : 'en',
        )
        if (request === generation) presentation.value = data
      } catch {
        if (request === generation) unavailable.value = true
      } finally {
        if (request === generation) loading.value = false
      }
    },
    { immediate: true, flush: 'sync' },
  )
  onScopeDispose(() => {
    ++generation
  })
  return { presentation, loading, unavailable }
}
