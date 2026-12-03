import { computed } from 'vue'
import { useAuthStore } from '@/stores/auth'
import { usePageStore } from '@/stores/page'

export function useMediaAccess() {
  const auth = useAuthStore()
  const pages = usePageStore()
  const owner = computed(() => auth.user?.role === 'owner' || auth.user?.role === 'superadmin')
  return {
    canReadMedia: computed(
      () => owner.value || pages.pages.some((page) => page.permissions.media.read),
    ),
    canDeleteUnused: computed(
      () => owner.value || pages.pages.some((page) => page.permissions.media.write),
    ),
  }
}
