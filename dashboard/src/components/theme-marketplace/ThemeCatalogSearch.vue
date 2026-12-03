<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { PhMagnifyingGlass } from '@phosphor-icons/vue'
import type { MarketplaceNavigation } from '@/api/themeMarketplace'
import MadlinkSelectField from '@/components/ui/MadlinkSelectField.vue'

defineProps<{ disabled: boolean }>()
const navigation = defineModel<MarketplaceNavigation>('navigation', { required: true })
const { t } = useI18n()
const query = computed({
  get: () => navigation.value.query,
  set: (query) => {
    navigation.value = { ...navigation.value, query, catalogPage: 1, localPage: 1 }
  },
})
const origin = computed({
  get: () => navigation.value.origin,
  set: (origin) => {
    navigation.value = { ...navigation.value, origin, catalogPage: 1 }
  },
})
const originOptions = computed(() => [
  { value: 'all', label: t('marketplace.all') },
  { value: 'official', label: t('theme.origin_official') },
  { value: 'community', label: t('theme.origin_community') },
])
</script>

<template>
  <div
    class="catalog-search"
    :class="{ 'is-disabled': disabled }"
  >
    <PhMagnifyingGlass
      :size="20"
      aria-hidden="true"
    />
    <input
      v-model="query"
      type="search"
      :disabled="disabled"
      :placeholder="t('marketplace.search')"
      :aria-label="t('marketplace.search')"
    />
    <MadlinkSelectField
      v-model="origin"
      class="origin-filter"
      :disabled="disabled"
      :options="originOptions"
      :placeholder="t('marketplace.all')"
      :aria-label="t('marketplace.origin_filter')"
      :content-layer="202"
      content-class="marketplace-select"
    />
  </div>
</template>

<style scoped>
.catalog-search {
  position: absolute;
  top: 1.428571rem;
  right: 5.714286rem;
  display: flex;
  align-items: center;
  gap: 0.571429rem;
  max-width: 30.857143rem;
  width: var(--marketplace-search-width, 42%);
  min-height: var(--marketplace-control-height, 3.143rem);
  padding-left: 0.857143rem;
  border-radius: 0.714286rem;
  background: var(--secondary);
  color: var(--secondary-foreground);
}
.catalog-search input {
  min-width: 0;
  min-height: var(--marketplace-control-height, 3.143rem);
  border: 0;
  background: transparent;
  color: inherit;
  font-size: 1rem;
}
.catalog-search input {
  width: 100%;
}
.catalog-search input::placeholder {
  color: var(--muted-foreground) !important;
}
.origin-filter {
  flex: 0 0 auto;
  max-width: 50%;
}
.origin-filter :deep(.madlink-select-field__trigger) {
  min-height: var(--marketplace-control-height, 3.143rem);
  border: 0;
  border-left: 1px solid var(--border);
  border-radius: 0 0.714286rem 0.714286rem 0;
  background: transparent;
  color: inherit;
  font-size: 1rem;
  padding: 0 0.571429rem;
}
.catalog-search input::placeholder {
  color: var(--secondary-foreground);
}
.catalog-search.is-disabled {
  opacity: 0.5;
}
.catalog-search input:disabled {
  cursor: not-allowed;
}
@media (max-width: 1023px) {
  .catalog-search {
    position: static;
    width: calc(100% - 4rem);
    max-width: none;
  }
}
@media (max-width: 639px) {
  .catalog-search {
    gap: 0.285714rem;
    padding-left: 0.571429rem;
  }
  .catalog-search > svg {
    display: none;
  }
}
</style>
