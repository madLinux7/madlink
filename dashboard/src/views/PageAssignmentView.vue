<script setup lang="ts">
import { Waypoints } from '@lucide/vue'
import { useI18n } from 'vue-i18n'
import PageHeading from '@/components/ui/PageHeading.vue'
import PageAssignmentForm from '@/components/accounts/PageAssignmentForm.vue'
const { t } = useI18n()
</script>
<template>
  <div class="assignment-view v-stack">
    <PageHeading
      :icon="Waypoints"
      :title="t('ownership.title')"
      :description="t('ownership.description')"
      :eyebrow="t('nav.administration')"
    />
    <PageAssignmentForm />
  </div>
</template>
<style scoped>
.assignment-view {
  width: 100%;
  max-width: 980px;
  min-width: 0;
  margin-inline: auto;
}
</style>
