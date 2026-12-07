<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import { PhWarningCircle } from '@phosphor-icons/vue'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { usePageDraftStore } from '@/stores/pageDraft'
import { PhArrowCounterClockwise } from '@phosphor-icons/vue'
import ThemeMarketplaceDialog from '@/components/theme-marketplace/ThemeMarketplaceDialog.vue'
import { PanelsTopLeft } from '@lucide/vue'
import ThemeCardGrid from '@/components/design/ThemeCardGrid.vue'

const props = withDefaults(defineProps<{ readOnly?: boolean }>(), { readOnly: false })
const marketplaceOpen = ref(false)
const marketplaceSlug = ref<string | null>(null)
const marketplacePageId = ref('')
const returnFocus = ref<HTMLElement | null>(null)
const cardGrid = ref<InstanceType<typeof ThemeCardGrid> | null>(null)
const { t } = useI18n()
const pageStore = usePageDraftStore()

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

    <ThemeCardGrid
      ref="cardGrid"
      :active-slug="pageStore.page?.theme ?? ''"
      :disabled="readOnly"
      :with-extras="!readOnly"
      @select="selectTheme"
      @info="openMarketplace"
      @marketplace="openMarketplace"
    />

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
      :fallback-focus="cardGrid?.marketplaceTrigger ?? null"
      @update:open="marketplaceOpen = $event"
      @use="useMarketplaceTheme"
    />
  </BorderHeadingCard>
</template>

<style scoped>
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
