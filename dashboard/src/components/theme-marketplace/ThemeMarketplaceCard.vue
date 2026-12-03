<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { PhArrowUpRight, PhStar, PhUserCircle } from '@phosphor-icons/vue'
import type { MarketplaceTheme } from '@/api/themeMarketplace'
import ThemeVerificationStatus from '@/components/design/ThemeVerificationStatus.vue'
import VerifiedThemeMark from './VerifiedThemeMark.vue'
import OfficialThemeMark from './OfficialThemeMark.vue'
import ThemePreview from './ThemePreview.vue'
import { cardMetadata } from './marketplacePresentation'
const props = defineProps<{ theme: MarketplaceTheme; historical: boolean }>()
defineEmits<{ details: [slug: string, trigger: HTMLElement] }>()
const { t, locale } = useI18n()
const starCheckedAt = computed(() =>
  props.theme.card.repository.checked_at
    ? new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium', timeStyle: 'short' }).format(
        new Date(props.theme.card.repository.checked_at),
      )
    : null,
)
const metadata = computed(() => cardMetadata(props.theme))
const name = computed(() => props.theme.installed?.name ?? props.theme.name)
const avatarFailed = ref(false)
</script>
<template>
  <article class="theme-card">
    <ThemePreview
      :name="name"
      :image="metadata?.preview_image_url"
      :gradient="metadata?.preview_gradient"
    >
      <span
        v-if="theme.card.tags[0]"
        class="main-tag"
        >{{ theme.card.tags[0].label }}</span
      >
    </ThemePreview>
    <div class="card-body">
      <div class="card-heading">
        <span
          class="avatar"
          aria-hidden="true"
        >
          <img
            v-if="theme.card.repository.avatar_url && !avatarFailed"
            :src="theme.card.repository.avatar_url"
            alt=""
            width="36"
            height="36"
            @error="avatarFailed = true"
          />
          <PhUserCircle
            v-else
            :size="28"
            aria-hidden="true"
          />
        </span>
        <h3>{{ name }}</h3>
        <VerifiedThemeMark
          v-if="theme.installed?.verified"
          :historical="theme.installed?.verification_historical"
        />
        <OfficialThemeMark v-if="theme.origin === 'official'" />
        <span
          v-if="theme.installed"
          class="installed-version"
          :aria-label="
            t('marketplace.installed_version', { version: theme.installed.theme_version })
          "
          >v{{ theme.installed.theme_version }}</span
        >
      </div>
      <p
        v-if="theme.card.summary"
        class="excerpt"
      >
        {{ theme.card.summary }}
      </p>
      <div
        v-if="
          !theme.installed || !theme.installed.verified || theme.installed.available_theme_version
        "
        class="card-status"
      >
        <ThemeVerificationStatus
          v-if="theme.installed"
          :theme="theme.installed"
          hide-origin
          hide-verified
          hide-checked-at
        />
        <template v-else>
          <span>
            <template v-if="theme.origin !== 'official'">
              {{ t(`theme.origin_${theme.origin}`) }} ·
            </template>
            {{ t('marketplace.not_installed') }}
          </span>
          <span>{{
            t(historical ? 'marketplace.catalog_historical' : 'marketplace.catalog_current')
          }}</span>
        </template>
      </div>
      <div class="card-footer">
        <button
          type="button"
          class="details-button"
          :aria-label="t('marketplace.details', { name })"
          @click="$emit('details', theme.slug, $event.currentTarget as HTMLElement)"
        >
          {{ t('marketplace.view_details') }}
          <PhArrowUpRight
            :size="18"
            aria-hidden="true"
          />
        </button>
        <div class="statistics">
          <span
            v-if="theme.card.repository.stars !== null"
            :title="starCheckedAt ? t('theme.last_checked', { date: starCheckedAt }) : undefined"
            :aria-label="
              t('marketplace.stars', { count: theme.card.repository.stars }) +
              (starCheckedAt ? ', ' + t('theme.last_checked', { date: starCheckedAt }) : '')
            "
            ><PhStar
              :size="15"
              weight="bold"
              class="star-icon"
              aria-hidden="true"
            />{{ theme.card.repository.stars }}</span
          >
        </div>
      </div>
    </div>
  </article>
</template>
<style scoped>
.theme-card {
  min-width: 0;
  display: flex;
  flex-direction: column;
  overflow: hidden;
  border: 1px solid var(--border);
  border-radius: 1.142857rem;
  background: var(--card);
  color: var(--card-foreground);
  box-shadow: var(--shadow-sm);
  transition: box-shadow 140ms ease;
}
.main-tag {
  position: absolute;
  top: 0.857143rem;
  right: 0.857143rem;
  padding: 0.428571rem 0.857143rem;
  border-radius: 999px;
  background: color-mix(in srgb, var(--card) 45%, transparent);
  color: var(--foreground);
  box-shadow: var(--shadow-sm);
  backdrop-filter: blur(8px);
  font-size: 0.928571rem;
}
.card-body {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: 1rem;
  padding: 1.285714rem;
}
.card-heading {
  display: flex;
  align-items: center;
  gap: 0.714286rem;
  min-width: 0;
}
.card-heading h3 {
  margin: 0;
  font-family: var(--font-sans);
  font-size: 1.428571rem;
  line-height: 1.25;
  overflow-wrap: anywhere;
}
.installed-version {
  margin-left: auto;
  flex-shrink: 0;
  font-family: var(--font-mono);
  font-size: 0.928571rem;
  color: var(--muted-foreground);
  text-align: right;
}
.avatar {
  width: 2.571429rem;
  height: 2.571429rem;
  flex-shrink: 0;
  display: grid;
  place-content: center;
  border-radius: 50%;
  overflow: hidden;
  background: var(--secondary);
  color: var(--secondary-foreground);
}
.avatar img {
  width: 100%;
  height: 100%;
}
.excerpt {
  font-size: 1rem;
  line-height: 1.5;
  color: var(--muted-foreground);
}
.card-status {
  display: flex;
  flex-direction: column;
  gap: 0.285714rem;
  font-size: 0.928571rem;
  color: var(--muted-foreground);
}
.card-status :deep(.theme-status) {
  font-size: inherit;
}
.card-footer {
  margin-top: auto;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.571429rem;
}
.details-button {
  display: inline-flex;
  align-items: center;
  gap: 0.285714rem;
  min-height: 3.143rem;
  padding: 0.571429rem 0.857143rem;
  border: 0;
  border-radius: 0.571429rem;
  background: var(--primary);
  color: var(--primary-foreground);
  font-size: 0.928571rem;
  font-weight: 600;
  cursor: pointer;
}
.details-button:hover {
  background: var(--primary-hover);
}
.details-button:focus-visible {
  outline: 2px solid var(--ring);
  box-shadow: 0 0 0 1px var(--foreground);
  outline-offset: 3px;
}
.statistics {
  display: flex;
  gap: 0.428571rem;
}
.statistics span {
  display: inline-flex;
  align-items: center;
  gap: 0.285714rem;
  padding: 0.428571rem;
  border-radius: 0.428571rem;
  background: var(--secondary);
  color: var(--secondary-foreground);
  font: 0.928571rem var(--font-mono);
}
.star-icon {
  color: var(--star-gold);
}
@media (hover: hover) {
  .theme-card:hover {
    box-shadow: 0 2px 8px color-mix(in srgb, var(--primary) 15%, transparent);
  }
}
@media (max-width: 639px) {
  .card-heading h3 {
    font-size: 1.285714rem;
  }
}
@media (prefers-reduced-motion: reduce) {
  .theme-card {
    transition: none;
  }
}
</style>
