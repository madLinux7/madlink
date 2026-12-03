import { computed, onScopeDispose, shallowRef } from 'vue'
import { isAxiosError } from 'axios'
import { useI18n } from 'vue-i18n'
import * as api from '@/api/themeMarketplace'
import type { ThemeUpdateCandidate, ThemeUpdateTarget } from '@/api/themeMarketplace'
import { useThemeStore } from '@/stores/theme'

export function useThemeUpdates() {
  const { t, te } = useI18n()
  const themes = useThemeStore()
  const data = shallowRef<api.ThemeUpdateStatus | null>(null)
  const busy = shallowRef(false)
  const loading = shallowRef(false)
  const loadFailed = shallowRef(false)
  const successOpen = shallowRef(false)
  const errorOpen = shallowRef(false)
  const message = shallowRef('')
  let alive = true
  let generation = 0
  onScopeDispose(() => {
    alive = false
    ++generation
  })
  const eligible = computed(
    () =>
      data.value?.candidates.filter(
        (item) =>
          item.can_apply &&
          !item.locally_modified &&
          item.reason !== 'integrity_unknown' &&
          item.reason !== 'local_changes',
      ) ?? [],
  )

  function codeText(code: string | null): string {
    return code && te(`themeUpdates.codes.${code}`)
      ? t(`themeUpdates.codes.${code}`)
      : t('themeUpdates.blocked')
  }
  async function load(): Promise<void> {
    const request = ++generation
    loading.value = true
    loadFailed.value = false
    try {
      const result = await api.getThemeUpdates()
      if (alive && request === generation) data.value = result
    } catch {
      if (alive && request === generation) loadFailed.value = true
    } finally {
      if (alive && request === generation) loading.value = false
    }
  }
  function target(item: ThemeUpdateCandidate): ThemeUpdateTarget {
    return {
      slug: item.slug,
      theme_version: item.target_version,
      catalog_revision: item.catalog_revision,
      fingerprint: item.fingerprint,
    }
  }
  async function act(
    action: 'search' | 'batch' | 'single',
    item?: ThemeUpdateCandidate,
    overwrite = false,
  ): Promise<void> {
    if (busy.value || loading.value) return
    const request = ++generation
    busy.value = true
    try {
      const result =
        action === 'search'
          ? await api.searchThemeUpdates()
          : action === 'batch'
            ? await api.applyThemeUpdates(eligible.value.map(target))
            : item
              ? await api.applyThemeUpdate(target(item), overwrite)
              : null
      if (!result) return
      await themes.fetch(true).catch(() => undefined)
      if (!alive || request !== generation) return
      data.value = result
      const incomplete = result.state.results.some((entry) => entry.status !== 'updated')
      message.value = t(
        incomplete
          ? 'themeUpdates.partial'
          : action === 'search'
            ? 'themeUpdates.searchSuccess'
            : 'themeUpdates.applySuccess',
      )
      if (incomplete) errorOpen.value = true
      else successOpen.value = true
    } catch (error) {
      const conflict = isAxiosError(error) && error.response?.status === 409
      if (alive && request === generation) {
        message.value = t(conflict ? 'themeUpdates.conflict' : 'themeUpdates.failed')
        errorOpen.value = true
      }
      // Resolve lost responses and stale pins through the offline status endpoint.
      try {
        const result = await api.getThemeUpdates()
        await themes.fetch(true).catch(() => undefined)
        if (alive && request === generation) data.value = result
      } catch {
        /* Preserve the last observed status. */
      }
    } finally {
      if (alive && request === generation) busy.value = false
    }
  }
  return {
    data,
    busy,
    loading,
    loadFailed,
    eligible,
    successOpen,
    errorOpen,
    message,
    codeText,
    load,
    act,
  }
}
