import { onScopeDispose, readonly, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { fetchAboutInformation, type AboutInformation } from '@/api/about'

export function useAboutInformation() {
  const { locale } = useI18n()
  const information = shallowRef<AboutInformation | null>(null)
  const loading = shallowRef(true)
  const failed = shallowRef(false)
  let controller: AbortController | null = null

  async function load(): Promise<void> {
    controller?.abort()
    const request = new AbortController()
    controller = request
    loading.value = true
    failed.value = false

    try {
      const result = await fetchAboutInformation(
        locale.value.startsWith('de') ? 'de' : 'en',
        request.signal,
      )
      if (!request.signal.aborted) information.value = result
    } catch {
      if (!request.signal.aborted) failed.value = true
    } finally {
      if (!request.signal.aborted) loading.value = false
    }
  }

  watch(() => (locale.value.startsWith('de') ? 'de' : 'en'), load, { immediate: true })
  onScopeDispose(() => controller?.abort())

  return {
    information: readonly(information),
    loading: readonly(loading),
    failed: readonly(failed),
    load,
  }
}
