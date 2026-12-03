<script setup lang="ts">
import { Settings } from '@lucide/vue'

import { useI18n } from 'vue-i18n'
import GlobalSettingsForm from '@/components/settings/GlobalSettingsForm.vue'
import PageHeading from '@/components/ui/PageHeading.vue'
const { t } = useI18n()
</script>
<template>
  <div class="global-settings-view v-stack">
    <PageHeading
      :icon="Settings"
      :description="t('global_settings.description')"
      :title="t('global_settings.title')"
      :eyebrow="t('nav.administration')"
    />
    <GlobalSettingsForm />
  </div>
</template>

<style scoped>
.global-settings-view {
  width: 100%;
  max-width: 980px;
  min-width: 0;
  margin-inline: auto;
}
</style>
