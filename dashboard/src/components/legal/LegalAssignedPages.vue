<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { Legal } from '@/types'

const props = defineProps<{
  legal: Legal | null
  title: string
}>()

const { t } = useI18n()

const pages = computed(() => props.legal?.assigned_pages ?? [])
const otherCount = computed(() => props.legal?.other_assigned_pages_count ?? 0)
</script>

<template>
  <Transition name="collapse">
    <div
      v-if="pages.length || otherCount"
      class="legal-assigned-pages"
    >
      <p>{{ title }}</p>
      <ol
        v-if="pages.length"
        class="numbered-list"
      >
        <li
          v-for="page in pages"
          :key="page.id"
        >
          /{{ page.slug }}
        </li>
      </ol>
      <p v-if="otherCount">{{ t('legal.other_assigned_pages', { count: otherCount }) }}</p>
    </div>
  </Transition>
</template>

<style scoped>
.legal-assigned-pages {
  display: grid;
  gap: 4px;
  color: var(--muted-foreground);
  font-size: 14px;
  line-height: 1.5;
  overflow-wrap: anywhere;
}
</style>
