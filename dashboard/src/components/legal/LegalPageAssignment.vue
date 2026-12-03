<script setup lang="ts">
import { PhScales } from '@phosphor-icons/vue'
import { ref, watch } from 'vue'
import LegalPageAssignmentBlock from './LegalPageAssignmentBlock.vue'
import { useLegalStore } from '@/stores/legal'
import { usePageDraftStore } from '@/stores/pageDraft'
import { useI18n } from 'vue-i18n'
import PageHeading from '@/components/ui/PageHeading.vue'

const legalStore = useLegalStore()
const draftStore = usePageDraftStore()
const { t } = useI18n()

const localAssignments = ref<Record<string, string | null>>({})
const isInitializing = ref(true)

watch(
  () => [legalStore.pageAssignment, draftStore.legalIds] as const,
  ([newAssignment]) => {
    isInitializing.value = true
    const newLocal: Record<string, string | null> = {}
    for (const id of draftStore.legalIds) {
      const legal =
        legalStore.legals.find((item) => item.id === id) ??
        Object.values(newAssignment ?? {}).find((item) => item.id === id)
      if (legal) newLocal[legal.type] = id
    }
    localAssignments.value = newLocal
    setTimeout(() => {
      isInitializing.value = false
    }, 50)
  },
  { immediate: true, deep: true },
)

watch(
  localAssignments,
  (assignments) => {
    if (isInitializing.value) return
    draftStore.setLegalIds(Object.values(assignments).filter((id): id is string => id !== null))
  },
  { deep: true },
)
</script>

<template>
  <div class="v-stack">
    <PageHeading
      :icon="PhScales"
      :title="t('nav.legal')"
      :description="t('page_heading.page_legal_desc')"
    />

    <LegalPageAssignmentBlock
      type="imprint"
      :title="t('legal.imprint_title')"
      :modelValue="localAssignments['imprint'] || null"
      @update:modelValue="(id) => (localAssignments['imprint'] = id)"
    />
    <LegalPageAssignmentBlock
      type="privacy_policy"
      :title="t('legal.privacy_title')"
      :modelValue="localAssignments['privacy_policy'] || null"
      @update:modelValue="(id) => (localAssignments['privacy_policy'] = id)"
    />
    <LegalPageAssignmentBlock
      type="terms_of_service"
      :title="t('legal.terms_title')"
      :modelValue="localAssignments['terms_of_service'] || null"
      @update:modelValue="(id) => (localAssignments['terms_of_service'] = id)"
    />
    <LegalPageAssignmentBlock
      type="cancellation_policy"
      :title="t('legal.cancellation_title')"
      :modelValue="localAssignments['cancellation_policy'] || null"
      @update:modelValue="(id) => (localAssignments['cancellation_policy'] = id)"
    />
  </div>
</template>
