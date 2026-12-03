import { defineStore } from 'pinia'
import { ref } from 'vue'
import * as linksApi from '@/api/links'
import type { Link } from '@/types'
import { usePageDraftStore } from './pageDraft'

export const useLinksStore = defineStore('links', () => {
  const links = ref<Link[]>([])
  const loading = ref(false)

  async function fetch(slug: string): Promise<void> {
    loading.value = true
    try {
      links.value = await linksApi.getLinks(slug)
      const draftStore = usePageDraftStore()
      if (draftStore.page && !draftStore.isDirty) draftStore.setLinks(links.value)
    } finally {
      loading.value = false
    }
  }

  function acceptSavedLinks(updated: Link[]): void {
    links.value = updated.map((link) => ({ ...link }))
  }

  return { links, loading, fetch, acceptSavedLinks }
})
