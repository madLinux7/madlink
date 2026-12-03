<script setup lang="ts">
import { PhHeart } from '@phosphor-icons/vue'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { usePageDraftStore } from '@/stores/pageDraft'
import SupportLinksEditor from '@/components/profile/SupportLinksEditor.vue'
import PageHeading from '@/components/ui/PageHeading.vue'

const { t } = useI18n()
const draftStore = usePageDraftStore()

const errors = computed<Record<string, string>>(() => {
  void draftStore.isValid
  return draftStore.errors
})
</script>

<template>
  <div class="v-stack">
    <PageHeading
      :icon="PhHeart"
      :title="t('nav.support')"
      :description="t('page_heading.support_desc')"
    />

    <SupportLinksEditor :errors="errors" />
  </div>
</template>
