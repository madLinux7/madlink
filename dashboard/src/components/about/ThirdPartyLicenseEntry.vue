<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { LicenseText, ThirdPartyNotice } from '@/api/about'
import LicenseDisclosure from './LicenseDisclosure.vue'
import LicenseTextBlock from './LicenseTextBlock.vue'

const props = defineProps<{
  entry: ThirdPartyNotice
  licenseTexts: ReadonlyMap<string, LicenseText>
}>()
const { t } = useI18n()
const texts = computed(() =>
  props.entry.license_text_ids.flatMap((id) => {
    const text = props.licenseTexts.get(id)
    return text ? [text] : []
  }),
)
</script>

<template>
  <article class="third-party">
    <LicenseDisclosure>
      <template #title>
        {{ entry.name }} <span class="muted">{{ entry.spdx ?? t('about.unconfirmed') }}</span>
      </template>
      <div class="entry-details">
        <p>
          {{ t('about.version') }}: {{ entry.versions.join(', ') || t('about.unknown_version') }}
        </p>
        <p>{{ t(`about.status.${entry.status}`) }}</p>
        <a
          :href="entry.origin"
          target="_blank"
          rel="noopener noreferrer"
          >{{ t('about.origin') }}</a
        >
        <p class="attribution">{{ entry.attribution }}</p>
        <p v-if="entry.notes">{{ entry.notes }}</p>
        <p v-if="texts.length === 0">{{ t('about.no_text') }}</p>
        <LicenseTextBlock
          v-for="text in texts"
          :key="text.id"
          :reference="text"
        />
      </div>
    </LicenseDisclosure>
  </article>
</template>

<style scoped>
.third-party {
  border-top: 1px solid var(--border);
}
.entry-details {
  padding: 0 8px 12px;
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
.muted {
  color: var(--muted-foreground);
  font-size: 13px;
}
.attribution {
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
</style>
