import { shallowRef, watch, onScopeDispose } from 'vue'

export function useMediaSearch() {
  const query = shallowRef('')
  const search = shallowRef('')
  const pending = shallowRef(false)
  const searchRevision = shallowRef(0)
  let timer: ReturnType<typeof setTimeout> | undefined
  function apply(value: string) {
    search.value = value
    pending.value = false
    searchRevision.value += 1
  }
  watch(
    query,
    (value) => {
      clearTimeout(timer)
      const normalized = value.trim()
      if (!normalized) {
        apply('')
        return
      }
      pending.value = true
      timer = setTimeout(() => {
        apply(normalized)
      }, 250)
    },
    { flush: 'sync' },
  )
  onScopeDispose(() => clearTimeout(timer))
  return { query, search, pending, searchRevision }
}
