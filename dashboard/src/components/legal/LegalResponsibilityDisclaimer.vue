<script setup lang="ts">
import { PhWarning } from '@phosphor-icons/vue'
import { useI18n } from 'vue-i18n'
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'

const { t } = useI18n()
</script>

<template>
  <BorderHeadingCard
    as="section"
    tone="warning"
    :icon="PhWarning"
    :title="t('legal.responsibility_title')"
  >
    <i18n-t
      keypath="legal.responsibility_body"
      tag="p"
      scope="global"
      class="legal-responsibility__body"
    >
      <template #guide>
        <strong>{{ t('legal.responsibility_guide') }}</strong>
      </template>
      <template #review>
        <strong>{{ t('legal.responsibility_review') }}</strong>
      </template>
    </i18n-t>
  </BorderHeadingCard>
</template>

<style scoped>
.legal-responsibility__body {
  margin: 12px 0 0;
  color: var(--foreground);
  line-height: 1.5;
}
</style>
