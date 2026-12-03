<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import verifiedBadgePrimaryUrl from '../../../../public/assets/verified_badge_primary.svg?url'
defineProps<{ historical?: boolean }>()
const { t } = useI18n()
</script>
<template>
  <img
    class="verified-mark"
    :src="verifiedBadgePrimaryUrl"
    :alt="t(historical ? 'theme.verified_historical' : 'theme.verified')"
    :title="t(historical ? 'theme.verified_historical' : 'theme.verified')"
    width="20"
    height="20"
  />
</template>
<style scoped>
.verified-mark {
  display: inline-block;
  width: 20px;
  height: 20px;
  flex-shrink: 0;
  overflow: hidden;
  vertical-align: middle;
}
</style>
