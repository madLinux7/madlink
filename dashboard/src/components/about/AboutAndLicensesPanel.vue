<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { PhInfo } from '@phosphor-icons/vue'
import PageHeading from '@/components/ui/PageHeading.vue'
import { useAboutInformation } from '@/composables/useAboutInformation'
import AboutAndLicensesContent from './AboutAndLicensesContent.vue'

const { t } = useI18n()
const { information, loading, failed, load } = useAboutInformation()
</script>

<template>
  <div class="about v-stack">
    <PageHeading
      :icon="PhInfo"
      :eyebrow="t('page_heading.settings')"
      :title="t('nav.about_and_licenses')"
      :description="t('about.description')"
    />
    <Transition
      name="collapse"
      mode="out-in"
    >
      <p
        v-if="loading"
        key="loading"
        role="status"
      >
        {{ t('about.loading') }}
      </p>
      <div
        v-else-if="failed"
        key="error"
        class="error-card"
        role="alert"
      >
        <p>{{ t('about.error') }}</p>
        <button
          type="button"
          class="btn btn-secondary"
          @click="load"
        >
          {{ t('about.retry') }}
        </button>
      </div>
      <AboutAndLicensesContent
        v-else-if="information"
        key="information"
        :information="information"
      />
    </Transition>
  </div>
</template>

<style scoped>
.about {
  width: 100%;
  max-width: 960px;
  margin: 0 auto;
}
.error-card {
  padding: 20px;
  background: var(--card);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
}
.error-card p {
  margin-bottom: 12px;
}
</style>
