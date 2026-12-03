import { computed, onMounted, onScopeDispose, ref, watch } from 'vue'
import type { DraftLink } from '@/types'

export function useLinkSchedule(
  link: () => Partial<Pick<DraftLink, 'schedule_start' | 'schedule_end'>>,
) {
  const hasSchedule = computed(() => Boolean(link().schedule_start || link().schedule_end))
  const isScheduleActive = ref(false)
  let timer: ReturnType<typeof setTimeout> | undefined

  function refresh() {
    clearTimeout(timer)
    const bounds = link()
    const start = bounds.schedule_start ? Date.parse(bounds.schedule_start) : null
    const end = bounds.schedule_end ? Date.parse(bounds.schedule_end) : null
    const now = Date.now()
    const valid =
      (start === null || Number.isFinite(start)) &&
      (end === null || Number.isFinite(end)) &&
      (start === null || end === null || start < end)
    isScheduleActive.value =
      hasSchedule.value && valid && (start === null || start <= now) && (end === null || now <= end)
    if (!valid) return
    const next = Math.min(
      start !== null && start > now ? start : Infinity,
      end !== null && end >= now ? end + 1 : Infinity,
    )
    if (Number.isFinite(next)) timer = setTimeout(refresh, Math.min(2147483647, next - now))
  }

  watch(() => [link().schedule_start, link().schedule_end], refresh, { immediate: true })
  onMounted(() => {
    document.addEventListener('visibilitychange', refresh)
    window.addEventListener('focus', refresh)
    refresh()
  })
  onScopeDispose(() => {
    clearTimeout(timer)
    document.removeEventListener('visibilitychange', refresh)
    window.removeEventListener('focus', refresh)
  })
  return { hasSchedule, isScheduleActive }
}
