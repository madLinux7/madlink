<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import { PhWarningCircle } from '@phosphor-icons/vue'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { usePageDraftStore } from '@/stores/pageDraft'
import { useThemeStore } from '@/stores/theme'
import { PhArrowCounterClockwise, PhInfo, PhStorefront } from '@phosphor-icons/vue'
import ThemeMarketplaceDialog from '@/components/theme-marketplace/ThemeMarketplaceDialog.vue'
import { PanelsTopLeft } from '@lucide/vue'
import verifiedBadgePrimaryUrl from '../../../../public/assets/verified_badge_primary.svg?url'

const props = withDefaults(defineProps<{ readOnly?: boolean }>(), { readOnly: false })
const marketplaceOpen = ref(false)
const marketplaceSlug = ref<string | null>(null)
const marketplacePageId = ref('')
const returnFocus = ref<HTMLElement | null>(null)
const marketplaceTrigger = ref<HTMLElement | null>(null)
const { t } = useI18n()
const pageStore = usePageDraftStore()
const themeStore = useThemeStore()

const previewGradients = computed(
  () => new Map(themeStore.gradients.map((gradient) => [gradient.value, gradient.css])),
)

const themeFaulty = computed(() => pageStore.page?.theme_faulty ?? false)
const restoringDefaults = ref(false)

watch(
  () => pageStore.page?.id,
  () => {
    marketplaceOpen.value = false
  },
)

function openMarketplace(event: MouseEvent, slug: string | null = null): void {
  if (!pageStore.page) return
  marketplaceSlug.value = slug
  marketplacePageId.value = pageStore.page.id
  returnFocus.value = event.currentTarget as HTMLElement
  marketplaceOpen.value = true
}

function useMarketplaceTheme(slug: string, pageId: string): void {
  if (pageStore.page?.id !== pageId || props.readOnly) return
  selectTheme(slug)
}

function selectTheme(slug: string) {
  if (props.readOnly) return
  pageStore.requestThemePreview()
  pageStore.patchPage({ theme: slug })
}

async function restoreDefaults(): Promise<void> {
  if (!pageStore.page || props.readOnly) return

  restoringDefaults.value = true
  try {
    pageStore.resetTheme(pageStore.page.theme)
  } finally {
    restoringDefaults.value = false
  }
}
</script>

<template>
  <BorderHeadingCard
    :icon="PanelsTopLeft"
    :title="t('theme.select_theme')"
    :description="t('theme.select_theme_desc')"
  >
    <template #action>
      <button
        class="btn btn-round"
        style="max-height: 43px"
        :title="t('theme.restore_defaults')"
        :disabled="readOnly || !pageStore.page || restoringDefaults"
        @click="restoreDefaults"
      >
        <span>{{ t('theme.defaults') }}</span>
        <PhArrowCounterClockwise :size="20" />
      </button>
    </template>

    <div class="theme-grid">
      <div
        v-for="theme in themeStore.themes"
        :key="theme.slug"
        class="theme-card"
        :class="{ 'theme-card--active': pageStore.page?.theme === theme.slug }"
      >
        <button
          class="theme-card__select"
          :disabled="readOnly"
          :aria-pressed="pageStore.page?.theme === theme.slug"
          @click="selectTheme(theme.slug)"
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
          class="theme-card__info"
          :aria-label="t('marketplace.details', { name: theme.name })"
          :title="t('marketplace.details', { name: theme.name })"
          @click="openMarketplace($event, theme.slug)"
        >
          <PhInfo :size="20" />
        </button>
      </div>
      <button
        v-if="!readOnly"
        ref="marketplaceTrigger"
        class="theme-card theme-card--marketplace"
        @click="openMarketplace($event)"
      >
        <PhStorefront
          :size="38"
          aria-hidden="true"
        />
        <span class="theme-card__name">Marketplace</span>
      </button>
    </div>

    <Transition name="collapse">
      <div
        v-if="themeFaulty"
        class="theme-faulty-banner"
      >
        <PhWarningCircle
          :size="20"
          class="theme-faulty-banner__icon"
        />
        <span class="theme-faulty-banner__text">
          {{ t('theme.faulty_title', { theme: pageStore.page?.theme ?? '' }) }}<br />
          {{ t('theme.faulty_hint') }}
        </span>
      </div>
    </Transition>

    <ThemeMarketplaceDialog
      :open="marketplaceOpen"
      :slug="marketplaceSlug"
      :read-only="readOnly"
      :page-id="marketplacePageId"
      :return-focus="returnFocus"
      :fallback-focus="marketplaceTrigger"
      @update:open="marketplaceOpen = $event"
      @use="useMarketplaceTheme"
    />
  </BorderHeadingCard>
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

.theme-faulty-banner {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  margin-top: 14px;
  padding: 12px 14px;
  border-radius: var(--radius-md);
  color: var(--destructive);
  background: var(--destructive-subtle);
  border: 1px solid color-mix(in oklch, var(--destructive) 35%, transparent);
}

.theme-faulty-banner__icon {
  flex-shrink: 0;
  color: var(--destructive);
  margin-top: 2px;
}

.theme-faulty-banner__text {
  font-size: 13px;
  line-height: 1.5;
  color: var(--foreground);
}
</style>
