<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import DashboardBrand from '@/components/ui/DashboardBrand.vue'
const { t } = useI18n()
</script>
<template>
  <span
    class="official-mark"
    role="img"
    :aria-label="t('theme.origin_official')"
    :title="t('theme.origin_official')"
  >
    <DashboardBrand
      variant="mark"
      aria-hidden="true"
    />
  </span>
</template>
<style scoped>
.official-mark {
  display: inline-flex;
  flex-shrink: 0;
  width: 20px;
  height: 20px;
  overflow: hidden;
  vertical-align: middle;
}
.official-mark :deep(.dashboard-brand),
.official-mark :deep(svg) {
  width: 20px;
  height: 20px;
}
</style>
