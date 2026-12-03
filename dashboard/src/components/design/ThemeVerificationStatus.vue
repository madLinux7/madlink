<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import verifiedBadgePrimaryUrl from '../../../../public/assets/verified_badge_primary.svg?url'
import type { ThemePreset } from '@/types'

const props = defineProps<{
  theme: Pick<
    ThemePreset,
    | 'origin'
    | 'builtin'
    | 'checked_at'
    | 'verified'
    | 'verification_historical'
    | 'verification_status'
    | 'available_theme_version'
  >
  hideOrigin?: boolean
  hideVerified?: boolean
  hideCheckedAt?: boolean
}>()
const { t, locale } = useI18n()
const checkedAt = computed(() =>
  props.theme.checked_at
    ? new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium', timeStyle: 'short' }).format(
        new Date(props.theme.checked_at),
      )
    : null,
)
</script>

<template>
  <span class="theme-status">
    <span v-if="!hideOrigin"
      >{{ t(`theme.origin_${theme.origin}`)
      }}<template v-if="theme.builtin"> · {{ t('theme.builtin') }}</template></span
    >
    <img
      v-if="theme.verified && !hideVerified"
      class="theme-status__verified"
      :src="verifiedBadgePrimaryUrl"
      :alt="t(theme.verification_historical ? 'theme.verified_historical' : 'theme.verified')"
      :title="t(theme.verification_historical ? 'theme.verified_historical' : 'theme.verified')"
      width="16"
      height="16"
    />
    <span v-else-if="!theme.verified">{{
      t(`theme.verification_${theme.verification_status}`)
    }}</span>
    <span v-if="checkedAt && !hideCheckedAt">{{
      t('theme.last_checked', { date: checkedAt })
    }}</span>
    <span v-if="theme.available_theme_version">{{
      t('theme.available_version', { version: theme.available_theme_version })
    }}</span>
  </span>
</template>

<style scoped>
.theme-status {
  display: flex;
  flex-direction: column;
  gap: 4px;
  font-size: 11px;
  line-height: 1.4;
  color: var(--muted-foreground);
  overflow-wrap: anywhere;
}
.theme-status__verified {
  display: block;
  width: 16px;
  height: 16px;
  flex-shrink: 0;
  overflow: hidden;
}
</style>
