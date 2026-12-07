import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import * as pageApi from '@/api/page'
import type { Page } from '@/types'
import { usePageDraftStore } from './pageDraft'
import { useLinksStore } from './links'

export const usePageStore = defineStore('page', () => {
  const pages = ref<Page[]>([])
  const page = ref<Page | null>(null)
  const originalPage = ref<Page | null>(null)
  const loading = ref(false)
  const saving = ref(false)

  const previewUrl = computed(() => {
    if (!page.value) return ''
    return `/preview/${page.value.slug}`
  })

  async function fetchAll(): Promise<void> {
    loading.value = true
    try {
      pages.value = await pageApi.getAllPages()
    } finally {
      loading.value = false
    }
  }

  async function fetch(slug: string): Promise<void> {
    loading.value = true
    try {
      const data = await pageApi.getPage(slug)
      page.value = JSON.parse(JSON.stringify(data))
      originalPage.value = data
      usePageDraftStore().hydrate(data, data.links ?? [])
    } finally {
      loading.value = false
    }
  }

  async function create(slug: string, theme: string): Promise<Page> {
    saving.value = true
    try {
      const newPage = await pageApi.createPage(slug, theme)
      pages.value.push(newPage)
      return newPage
    } finally {
      saving.value = false
    }
  }

  async function remove(slug: string): Promise<void> {
    saving.value = true
    try {
      await pageApi.deletePage(slug)
      pages.value = pages.value.filter((p) => p.slug !== slug)
      if (page.value?.slug === slug) {
        page.value = null
      }
    } finally {
      saving.value = false
    }
  }

  async function update(slug: string, data: Partial<Page>): Promise<void> {
    if (!page.value) return
    saving.value = true
    try {
      const updated = await pageApi.updatePage(slug, data)
      page.value = JSON.parse(JSON.stringify(updated))
      originalPage.value = updated
      const index = pages.value.findIndex((p) => p.slug === slug)
      if (index !== -1) pages.value[index] = { ...pages.value[index], ...updated }
    } finally {
      saving.value = false
    }
  }

  function clearCleanEditor(): void {
    const draft = usePageDraftStore()
    if (draft.isDirty) return
    page.value = null
    originalPage.value = null
    draft.clearCleanDraft()
    useLinksStore().acceptSavedLinks([])
  }

  function acceptSavedPage(updated: Page): void {
    page.value = JSON.parse(JSON.stringify(updated))
    originalPage.value = JSON.parse(JSON.stringify(updated))
    const index = pages.value.findIndex((item) => item.id === updated.id)
    if (index !== -1) pages.value[index] = { ...pages.value[index], ...updated }
  }

  return {
    pages,
    page,
    loading,
    saving,
    previewUrl,
    fetchAll,
    fetch,
    create,
    remove,
    update,
    acceptSavedPage,
    clearCleanEditor,
  }
})
