<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { PhInfo, PhStorefront } from '@phosphor-icons/vue'
import { useThemeStore } from '@/stores/theme'
import verifiedBadgePrimaryUrl from '../../../../public/assets/verified_badge_primary.svg?url'

/** `activeSlug` undefined means no theme is selected, so cards are plain actions. */
withDefaults(
  defineProps<{ activeSlug?: string; disabled?: boolean; withExtras?: boolean }>(),
  { activeSlug: undefined, disabled: false, withExtras: false },
)
const emit = defineEmits<{
  select: [slug: string]
  info: [event: MouseEvent, slug: string]
  marketplace: [event: MouseEvent]
}>()

const { t } = useI18n()
const themeStore = useThemeStore()
const marketplaceTrigger = ref<HTMLElement | null>(null)
const previewGradients = computed(
  () => new Map(themeStore.gradients.map((gradient) => [gradient.value, gradient.css])),
)

defineExpose({ marketplaceTrigger })
</script>

<template>
  <div class="theme-grid">
    <div
      v-for="theme in themeStore.themes"
      :key="theme.slug"
      class="theme-card"
      :class="{ 'theme-card--active': activeSlug === theme.slug }"
    >
      <button
        class="theme-card__select"
        :disabled="disabled"
        :aria-pressed="activeSlug === undefined ? undefined : activeSlug === theme.slug"
        @click="emit('select', theme.slug)"
      >
        <span
          class="theme-card__preview"
          :style="{
            backgroundImage: theme.preview_image_url
              ? `url('${theme.preview_image_url}')`
              : (previewGradients.get(theme.preview_gradient ?? '') ??
                theme.preview_gradient ??
                undefined),
          }"
        />
        <span class="theme-card__name"
          >{{ theme.name
          }}<img
            v-if="theme.verified === true"
            class="theme-card__official-badge"
            :src="verifiedBadgePrimaryUrl"
            :alt="
              t(theme.verification_historical ? 'theme.verified_historical' : 'theme.verified')
            "
        /></span>
      </button>
      <button
        v-if="withExtras"
        class="theme-card__info"
        :aria-label="t('marketplace.details', { name: theme.name })"
        :title="t('marketplace.details', { name: theme.name })"
        @click="emit('info', $event, theme.slug)"
      >
        <PhInfo :size="20" />
      </button>
    </div>
    <button
      v-if="withExtras"
      ref="marketplaceTrigger"
      class="theme-card theme-card--marketplace"
      @click="emit('marketplace', $event)"
    >
      <PhStorefront
        :size="38"
        aria-hidden="true"
      />
      <span class="theme-card__name">Marketplace</span>
    </button>
  </div>
</template>

<style scoped>
.theme-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(140px, 100%), 1fr));
  gap: 10px;
}

.theme-card {
  display: flex;
  flex-direction: column;
  align-items: center;
  position: relative;
  padding: 0;
  min-height: 137px;
  overflow: hidden;
  border: 1px solid var(--control-border);
  border-radius: var(--radius-md);
  background: var(--card);
  transition: border-color var(--transition);
}

.theme-card:hover {
  background: var(--secondary);
  border-color: var(--ring);
}

.theme-card--active {
  border-color: var(--primary);
  box-shadow: inset 0 -3px 0 var(--primary);
}

.theme-card__select {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
  width: 100%;
  height: 100%;
  padding: 12px;
  color: inherit;
  background: transparent;
  border: 0;
  cursor: pointer;
}
.theme-card__select:disabled {
  cursor: default;
}
.theme-card__info {
  position: absolute;
  top: 5px;
  right: 5px;
  display: grid;
  place-items: center;
  width: 28px;
  height: 28px;
  padding: 0;
  border: 1px solid var(--border);
  border-radius: 50%;
  color: var(--foreground);
  background: var(--card);
  cursor: pointer;
}
.theme-card--marketplace {
  justify-content: center;
  gap: 12px;
  padding: 12px;
  background: var(--primary);
  color: var(--primary-foreground);
  cursor: pointer;
}
.theme-card--marketplace:hover {
  background: var(--primary);
}
.theme-card__preview {
  display: block;
  width: 100%;
  height: 80px;
  background-size: cover;
  background-position: center;
  border-radius: 6px;
  overflow: hidden;
}

.theme-card__name {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 4px;
  font-size: 14px;
  font-weight: 500;
}

.theme-card__official-badge {
  display: block;
  width: 1em;
  height: 1em;
  flex-shrink: 0;
  overflow: hidden;
}
</style>
