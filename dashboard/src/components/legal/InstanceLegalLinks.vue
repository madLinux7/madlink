<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { getInstanceLegalUrls } from '@/api/instanceLegals'
import type { InstanceLegalType } from '@/types'

// 'below' is absolutely positioned: the parent must be `position: relative` so the card does not move.
withDefaults(defineProps<{ variant?: 'below' | 'card' }>(), { variant: 'below' })

const { t } = useI18n()
const urls = ref<Record<InstanceLegalType, string | null> | null>(null)

const links = computed(() =>
  (
    [
      ['imprint', t('legal.imprint_title')],
      ['privacy_policy', t('legal.privacy_title')],
    ] as const
  )
    .map(([type, label]) => ({ type, label, url: urls.value?.[type] ?? null }))
    .filter((link): link is { type: InstanceLegalType; label: string; url: string } =>
      Boolean(link.url),
    ),
)

onMounted(() => {
  getInstanceLegalUrls()
    .then((result) => (urls.value = result))
    .catch(() => (urls.value = null))
})
</script>

<template>
  <Transition name="collapse">
    <component
      :is="variant === 'card' ? 'section' : 'div'"
      v-if="links.length > 0"
      :class="{ 'card card--border-heading': variant === 'card' }"
    >
      <h2
        v-if="variant === 'card'"
        class="section-title card-border-heading"
      >
        {{ t('legal.instance_links_title') }}
      </h2>
      <nav
        class="instance-legal-links"
        :class="{ 'instance-legal-links--below': variant === 'below' }"
        :aria-label="t('legal.instance_links_title')"
      >
        <a
          v-for="link in links"
          :key="link.type"
          :href="link.url"
          target="_blank"
          rel="noopener noreferrer"
          >{{ link.label }}</a
        >
      </nav>
    </component>
  </Transition>
</template>

<style scoped>
.instance-legal-links {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 20px;
  font-size: 14px;
}

.instance-legal-links a {
  text-decoration: underline;
  text-underline-offset: 3px;
}

.card .instance-legal-links {
  margin: 12px 0;
}

.instance-legal-links--below {
  position: absolute;
  top: 100%;
  right: 0;
  left: 0;
  justify-content: center;
  padding-top: 12px;
  color: var(--muted-foreground);
}

.instance-legal-links--below a:hover {
  color: var(--foreground);
}
</style>
