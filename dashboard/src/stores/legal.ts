import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import * as legalApi from '@/api/legal'
import type { Legal, LegalType, PrivacyConfig } from '@/types'

export const useLegalStore = defineStore('legal', () => {
  const legals = ref<Legal[]>([])
  const activeLegal = ref<Legal | null>(null)
  // pageAssignment now keyed by legal type (one per type per page)
  const pageAssignment = ref<Record<string, Legal> | null>(null)
  const activeTab = ref<LegalType>('imprint')
  const loading = ref(false)
  const saving = ref(false)
  const isCreating = ref(false)

  /** Legals grouped by type (computed map). */
  const legalsByType = computed(() => {
    const map: Record<LegalType, Legal[]> = {
      imprint: [],
      privacy_policy: [],
      terms_of_service: [],
      cancellation_policy: [],
    }
    for (const l of legals.value) {
      if (map[l.type]) map[l.type].push(l)
    }
    return map
  })

  async function fetchAll(): Promise<void> {
    loading.value = true
    try {
      legals.value = await legalApi.getLegals()
    } finally {
      loading.value = false
    }
  }

  async function fetchPageAssignment(slug: string): Promise<void> {
    pageAssignment.value = await legalApi.getPageAssignment(slug)
    for (const legal of Object.values(pageAssignment.value ?? {})) {
      if (!legals.value.some((candidate) => candidate.id === legal.id)) {
        legals.value.push(legal)
      }
    }
  }

  async function fetchPageOptions(slug: string): Promise<void> {
    legals.value = await legalApi.getPageOptions(slug)
  }

  async function confirmInfrastructureReview(id: string, revision: number): Promise<void> {
    const updated = await legalApi.confirmInfrastructureReview(id, revision)
    // Preserve document identity so review confirmation cannot reset unsaved editor fields.
    for (const legal of [
      ...legals.value,
      activeLegal.value,
      ...Object.values(pageAssignment.value ?? {}),
    ]) {
      if (legal?.id === id) legal.infrastructure_review = updated.infrastructure_review
    }
  }

  /** Copies flag and permissions onto the held documents so open editors keep unsaved input. */
  function applyInstanceAssignment(updated: Legal[]): void {
    for (const source of updated) {
      for (const legal of [
        ...legals.value,
        activeLegal.value,
        ...Object.values(pageAssignment.value ?? {}),
      ]) {
        if (legal?.id !== source.id) continue
        legal.instance_wide = source.instance_wide
        legal.permissions = { ...source.permissions }
      }
    }
  }

  async function create(data: Partial<Legal>): Promise<Legal> {
    saving.value = true
    try {
      const legal = await legalApi.createLegal(data)
      legals.value.unshift(legal)
      return legal
    } finally {
      saving.value = false
    }
  }

  async function update(id: string, data: Partial<Legal>): Promise<Legal> {
    saving.value = true
    try {
      const updated = await legalApi.updateLegal(id, data)
      const idx = legals.value.findIndex((l) => l.id === id)
      if (idx !== -1) legals.value[idx] = updated
      if (activeLegal.value?.id === id) activeLegal.value = updated
      if (pageAssignment.value) {
        for (const [k, v] of Object.entries(pageAssignment.value)) {
          if (v.id === id) pageAssignment.value[k] = updated
        }
      }
      return updated
    } finally {
      saving.value = false
    }
  }

  async function remove(id: string, affectedPageIds: string[] = []): Promise<void> {
    saving.value = true
    try {
      await legalApi.deleteLegal(id, affectedPageIds)
      legals.value = legals.value.filter((l) => l.id !== id)
      if (activeLegal.value?.id === id) activeLegal.value = null
      if (pageAssignment.value) {
        for (const [k, v] of Object.entries(pageAssignment.value)) {
          if (v.id === id) delete pageAssignment.value[k]
        }
      }
    } finally {
      saving.value = false
    }
  }

  async function assign(slug: string, legalId: string, type: LegalType): Promise<void> {
    saving.value = true
    try {
      const legal = await legalApi.assignToPage(slug, legalId)
      if (!pageAssignment.value) pageAssignment.value = {}
      pageAssignment.value[type] = legal
    } finally {
      saving.value = false
    }
  }

  async function unassign(slug: string, legalId: string, type: LegalType): Promise<void> {
    saving.value = true
    try {
      await legalApi.unassignFromPage(slug, legalId)
      if (pageAssignment.value) delete pageAssignment.value[type]
    } finally {
      saving.value = false
    }
  }

  async function syncAssignments(slug: string, legalIds: string[]): Promise<void> {
    saving.value = true
    try {
      await legalApi.syncLegals(slug, legalIds)
      await fetchPageAssignment(slug)
    } finally {
      saving.value = false
    }
  }

  function acceptPageAssignmentIds(legalIds: string[]): void {
    pageAssignment.value = Object.fromEntries(
      legalIds
        .map((id) => legals.value.find((legal) => legal.id === id))
        .filter((legal): legal is Legal => legal !== undefined)
        .map((legal) => [legal.type, legal]),
    )
  }

  async function previewPrivacy(
    config: PrivacyConfig,
    lang: 'de' | 'en' = 'de',
    pageSlug?: string,
  ): Promise<string> {
    return legalApi.previewPrivacy(config, lang, pageSlug)
  }

  function setActive(legal: Legal | null) {
    activeLegal.value = legal
    if (legal) isCreating.value = false
  }

  function setCreating(val: boolean) {
    isCreating.value = val
    if (val) activeLegal.value = null
  }

  function setActiveTab(type: LegalType) {
    activeTab.value = type
    activeLegal.value = null
    isCreating.value = false
  }

  return {
    legals,
    activeLegal,
    pageAssignment,
    activeTab,
    loading,
    saving,
    isCreating,
    legalsByType,
    confirmInfrastructureReview,
    applyInstanceAssignment,
    fetchAll,
    fetchPageAssignment,
    fetchPageOptions,
    create,
    update,
    remove,
    assign,
    unassign,
    syncAssignments,
    acceptPageAssignmentIds,
    previewImprint: legalApi.previewImprint,
    previewPrivacy,
    setActive,
    setCreating,
    setActiveTab,
  }
})
