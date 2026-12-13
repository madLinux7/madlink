<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import DashboardBrand from '@/components/ui/DashboardBrand.vue'
import type { AboutInformation, LicenseCategory } from '@/api/about'
import LicenseDisclosure from './LicenseDisclosure.vue'
import LicenseTextBlock from './LicenseTextBlock.vue'
import ThirdPartyLicenseEntry from './ThirdPartyLicenseEntry.vue'
import InstanceLegalLinks from '@/components/legal/InstanceLegalLinks.vue'

const props = defineProps<{ information: AboutInformation }>()
const { t } = useI18n()
const categoryIds: LicenseCategory[] = ['libraries', 'fonts', 'icons_logo', 'geoip']
const categories = computed(() =>
  categoryIds.map((id) => ({
    id,
    entries: props.information.third_party.filter((entry) => entry.category === id),
  })),
)
const coreLicense = computed(() =>
  props.information.license_texts.find(
    (text) => text.id === props.information.license.license_text_id,
  ),
)
const licenseTexts = computed(
  () => new Map(props.information.license_texts.map((text) => [text.id, text])),
)
</script>

<template>
  <div class="v-stack">
    <section class="card card--border-heading setup-highlight">
      <h2 class="section-title card-border-heading">
        {{ information.application.name }}
        <span class="muted">v{{ information.application.version }}</span>
      </h2>
      <div class="about-brand">
        <DashboardBrand variant="lockup" />
        <div>
          <p>{{ information.application.copyright }}</p>
          <a
            :href="information.application.project_url"
            target="_blank"
            rel="noopener noreferrer"
            >{{ t('about.project') }}</a
          >
        </div>
      </div>
    </section>
    <InstanceLegalLinks variant="card" />
    <section class="card card--border-heading">
      <h2 class="section-title card-border-heading">{{ information.license.spdx }}</h2>
      <p>{{ information.license.explanation }}</p>
      <LicenseTextBlock
        v-if="coreLicense"
        :reference="coreLicense"
      />
    </section>
    <section class="card card--border-heading">
      <h2 class="section-title card-border-heading">{{ t('about.source') }}</h2>
      <a
        :href="information.source.repository_url"
        target="_blank"
        rel="noopener noreferrer"
        >{{ information.source.repository_url }}</a
      >
      <p>{{ information.source.notice }}</p>
    </section>
    <section class="card card--border-heading">
      <h2 class="section-title card-border-heading">{{ t('about.notices') }}</h2>
      <p
        v-for="notice in information.notices"
        :key="notice.id"
      >
        {{ notice.text }}
      </p>
    </section>
    <p class="muted">{{ t('about.catalog_scope') }}</p>
    <section
      v-for="category in categories"
      :key="category.id"
      class="card"
    >
      <LicenseDisclosure heading-tag="h2">
        <template #title>
          <span class="category-title"
            >{{ t(`about.categories.${category.id}`) }}
            <span class="muted">({{ category.entries.length }})</span></span
          >
        </template>
        <ThirdPartyLicenseEntry
          v-for="entry in category.entries"
          :key="entry.id"
          :entry="entry"
          :license-texts="licenseTexts"
        />
      </LicenseDisclosure>
    </section>
  </div>
</template>

<style scoped>
.card {
  min-width: 0;
  --card-padding: 16px;
  padding: var(--card-padding);
  color: var(--card-foreground);
  background: var(--card);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
}
h2,
.category-title {
  font-size: 18px;
  font-weight: 700;
}
h2 {
  margin: 0 0 12px;
}
p {
  margin: 12px 0;
  line-height: 1.6;
}
a {
  color: var(--foreground);
  text-decoration: underline;
  text-underline-offset: 3px;
  overflow-wrap: anywhere;
}
.about-brand {
  display: flex;
  align-items: center;
  gap: 20px;
}
.muted {
  color: var(--muted-foreground);
  font-size: 13px;
}
@media (max-width: 567px) {
  .card {
    --card-padding: 16px;
  }
  .about-brand {
    align-items: flex-start;
    gap: 12px;
  }
}
</style>
