<script setup lang="ts">
import { PhDatabase } from '@phosphor-icons/vue'
import { useI18n } from 'vue-i18n'
import PageHeading from '@/components/ui/PageHeading.vue'
import LegalInfrastructureForm from '@/components/legal/LegalInfrastructureForm.vue'
const { t } = useI18n()
</script>
<template>
  <div class="infrastructure-view v-stack">
    <PageHeading
      :icon="PhDatabase"
      :title="t('infrastructure.title')"
      :description="t('infrastructure.description')"
      :eyebrow="t('nav.legal')"
    />
    <LegalInfrastructureForm />
  </div>
</template>
<style scoped>
.infrastructure-view {
  width: 100%;
  max-width: 980px;
  min-width: 0;
  margin-inline: auto;
}
</style>
