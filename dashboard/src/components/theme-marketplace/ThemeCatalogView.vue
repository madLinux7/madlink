<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useTemplateRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { PhCaretLeft, PhCaretRight, PhDotsThreeVertical } from '@phosphor-icons/vue'
import {
  DropdownMenuRoot,
  DropdownMenuTrigger,
  DropdownMenuPortal,
  DropdownMenuContent,
  DropdownMenuItem,
} from 'reka-ui'
import type { MarketplaceCatalog, MarketplaceNavigation } from '@/api/themeMarketplace'
import ThemeMarketplaceCard from './ThemeMarketplaceCard.vue'
import ThemePagination from './ThemePagination.vue'
const props = defineProps<{ catalog: MarketplaceCatalog; busy: boolean; canRefresh: boolean }>()
defineEmits<{ details: [slug: string, trigger: HTMLElement]; refresh: [] }>()
const { t, locale } = useI18n()
const navigation = defineModel<MarketplaceNavigation>('navigation', { required: true })
const tag = computed({
  get: () => navigation.value.tag,
  set: (tag) => {
    navigation.value = { ...navigation.value, tag, catalogPage: 1, localPage: 1 }
  },
})
const catalogPage = computed({
  get: () => navigation.value.catalogPage,
  set: (catalogPage) => {
    navigation.value = { ...navigation.value, catalogPage }
  },
})
const localPage = computed({
  get: () => navigation.value.localPage,
  set: (localPage) => {
    navigation.value = { ...navigation.value, localPage }
  },
})
const scroll = useTemplateRef<HTMLElement>('scroll')
const tags = useTemplateRef<HTMLElement>('tags')
const hasLeft = ref(false)
const hasRight = ref(false)
let observer: ResizeObserver | undefined
const checkedAt = computed(() =>
  props.catalog.catalog.last_checked_at
    ? new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium', timeStyle: 'short' }).format(
        new Date(props.catalog.catalog.last_checked_at),
      )
    : null,
)
const filtered = computed(() => ({
  catalog: [...props.catalog.groups.official, ...props.catalog.groups.community],
  local: props.catalog.groups.local,
}))
const catalogPages = computed(() => Math.max(1, Math.ceil(filtered.value.catalog.length / 6)))
const localPages = computed(() => Math.max(1, Math.ceil(filtered.value.local.length / 6)))
const catalogItems = computed(() =>
  filtered.value.catalog.slice((catalogPage.value - 1) * 6, catalogPage.value * 6),
)
const localItems = computed(() =>
  filtered.value.local.slice((localPage.value - 1) * 6, localPage.value * 6),
)
watch(
  catalogPages,
  (pages) => {
    catalogPage.value = Math.min(catalogPage.value, pages)
  },
  { immediate: true },
)
watch(
  localPages,
  (pages) => {
    localPage.value = Math.min(localPage.value, pages)
  },
  { immediate: true },
)
function measureResults(element: Element): void {
  if (element instanceof HTMLElement) {
    element.style.setProperty('--results-height', `${element.scrollHeight}px`)
  }
}
function rememberTagScroll(event: Event): void {
  navigation.value.tagScrollLeft = (event.currentTarget as HTMLElement).scrollLeft
  updateOverflow()
}
function rememberScroll(event: Event): void {
  navigation.value.scrollTop = (event.currentTarget as HTMLElement).scrollTop
}
function updateOverflow() {
  const el = tags.value
  if (!el) return
  hasLeft.value = el.scrollLeft > 1
  hasRight.value = el.scrollLeft + el.clientWidth < el.scrollWidth - 1
}
function scrollTags(direction: number) {
  tags.value?.scrollBy({
    left: direction * 200,
    behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth',
  })
}
function revealTag(event: FocusEvent) {
  const target = event.target as HTMLElement
  const container = tags.value
  if (!container) return
  const left = target.offsetLeft - container.offsetLeft
  if (left < container.scrollLeft) container.scrollLeft = left
  else if (left + target.offsetWidth > container.scrollLeft + container.clientWidth)
    container.scrollLeft = left + target.offsetWidth - container.clientWidth
}
onMounted(() => {
  observer = new ResizeObserver(updateOverflow)
  if (tags.value) {
    observer.observe(tags.value)
    tags.value.scrollLeft = navigation.value.tagScrollLeft
  }
  if (scroll.value) scroll.value.scrollTop = navigation.value.scrollTop
  updateOverflow()
})
onBeforeUnmount(() => observer?.disconnect())
watch([locale, () => props.catalog.facets.tags], async () => {
  await nextTick()
  updateOverflow()
})
</script>
<template>
  <div class="catalog-view">
    <div class="tag-navigation">
      <div
        class="tag-window"
        :class="{ 'has-more': hasRight }"
      >
        <div
          ref="tags"
          class="tags"
          :aria-label="t('marketplace.tags')"
          @scroll="rememberTagScroll"
          @focusin="revealTag"
        >
          <button
            type="button"
            :aria-pressed="tag === 'all'"
            @click="tag = 'all'"
          >
            {{ t('marketplace.all') }}
          </button>
          <button
            v-for="item in catalog.facets.tags"
            :key="item.id"
            type="button"
            :aria-pressed="tag === item.id"
            @click="tag = item.id"
          >
            {{ item.label }}
          </button>
        </div>
      </div>
      <div class="tag-arrows">
        <button
          type="button"
          :disabled="!hasLeft"
          :aria-label="t('marketplace.tags_previous')"
          @click="scrollTags(-1)"
        >
          <PhCaretLeft
            :size="18"
            aria-hidden="true"
          />
        </button>
        <button
          type="button"
          :disabled="!hasRight"
          :aria-label="t('marketplace.tags_next')"
          @click="scrollTags(1)"
        >
          <PhCaretRight
            :size="18"
            aria-hidden="true"
          />
        </button>
        <DropdownMenuRoot v-if="canRefresh">
          <DropdownMenuTrigger :aria-label="t('marketplace.catalog_options')">
            <PhDotsThreeVertical
              :size="22"
              aria-hidden="true"
            />
          </DropdownMenuTrigger>
          <DropdownMenuPortal>
            <DropdownMenuContent
              class="catalog-menu"
              align="end"
              :side-offset="8"
              :collision-padding="8"
            >
              <DropdownMenuItem
                class="catalog-menu-item"
                :disabled="busy"
                @select="$emit('refresh')"
              >
                {{ t('marketplace.refresh') }}
              </DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenuPortal>
        </DropdownMenuRoot>
      </div>
    </div>
    <div
      ref="scroll"
      class="catalog-scroll"
      @scroll="rememberScroll"
    >
      <Transition name="collapse"
        ><p
          v-if="catalog.catalog.last_error"
          class="catalog-note"
        >
          {{
            t(
              checkedAt
                ? 'marketplace.catalog_unavailable'
                : 'marketplace.catalog_unavailable_no_cache',
            )
          }}
        </p></Transition
      >
      <section :aria-label="t('marketplace.catalog')">
        <Transition
          name="collapse"
          mode="out-in"
          @enter="measureResults"
          @before-leave="measureResults"
        >
          <div
            v-if="catalogItems.length"
            class="catalog-grid catalog-results"
          >
            <ThemeMarketplaceCard
              v-for="theme in catalogItems"
              :key="theme.slug"
              :theme="theme"
              :historical="catalog.catalog.historical"
              @details="(slug, trigger) => $emit('details', slug, trigger)"
            />
          </div>
          <div
            v-else
            class="catalog-results"
          >
            <p
              class="empty-state"
              role="status"
            >
              {{ t('marketplace.no_results') }}
            </p>
          </div>
        </Transition>
        <ThemePagination
          v-model="catalogPage"
          :pages="catalogPages"
          :label="t('marketplace.catalog')"
        />
      </section>
      <Transition name="collapse">
        <section
          v-if="catalog.groups.local.length"
          class="local-section"
          :aria-label="t('marketplace.local_themes')"
        >
          <h2>{{ t('marketplace.local_themes') }}</h2>
          <Transition
            name="collapse"
            mode="out-in"
            @enter="measureResults"
            @before-leave="measureResults"
          >
            <div
              v-if="localItems.length"
              class="catalog-grid catalog-results"
            >
              <ThemeMarketplaceCard
                v-for="theme in localItems"
                :key="theme.slug"
                :theme="theme"
                :historical="catalog.catalog.historical"
                @details="(slug, trigger) => $emit('details', slug, trigger)"
              />
            </div>
            <div
              v-else
              class="catalog-results"
            >
              <p
                class="empty-state"
                role="status"
              >
                {{ t('marketplace.no_results') }}
              </p>
            </div>
          </Transition>
          <ThemePagination
            v-model="localPage"
            :pages="localPages"
            :label="t('marketplace.local_themes')"
          />
        </section>
      </Transition>
    </div>
  </div>
</template>
<style scoped>
.catalog-view {
  display: flex;
  flex-direction: column;
  min-height: 0;
  gap: 1.428571rem;
}
.tag-navigation {
  display: flex;
  gap: 0.571429rem;
  min-width: 0;
}
.tag-window {
  position: relative;
  min-width: 0;
  flex: 1;
}
.tag-window.has-more::after {
  content: '';
  position: absolute;
  right: 0;
  top: 0;
  bottom: 0;
  width: 2.285714rem;
  pointer-events: none;
  background: linear-gradient(to right, transparent, var(--popover));
}
.tags {
  position: relative;
  display: flex;
  gap: 0.571429rem;
  overflow-x: auto;
  scrollbar-width: none;
  padding: 0.285714rem;
}
.tags button,
.tag-arrows button {
  flex-shrink: 0;
  min-height: 3.143rem;
  border: 1px solid var(--border);
  border-radius: 0.714286rem;
  background: var(--secondary);
  color: var(--secondary-foreground);
  cursor: pointer;
}
.tags button {
  padding: 0.571429rem 1.142857rem;
  font-size: 1rem;
}
.tags button[aria-pressed='true'] {
  background: var(--primary);
  color: var(--primary-foreground);
  border-color: var(--primary);
}
.tag-arrows {
  display: flex;
  align-items: center;
  gap: 0.428571rem;
}
.tag-arrows button {
  display: grid;
  place-content: center;
  min-width: 3.143rem;
}
.tag-arrows button:disabled {
  opacity: 0.45;
  cursor: default;
}
button:hover:not(:disabled):not([aria-pressed='true']) {
  background: var(--surface-hover);
}
button:focus-visible,
input:focus-visible,
select:focus-visible {
  outline: 2px solid var(--ring);
  box-shadow: 0 0 0 1px var(--foreground);
  outline-offset: 2px;
}
.catalog-scroll {
  overflow-y: auto;
  min-height: 0;
  overscroll-behavior: contain;
  padding: 0.142857rem 0.285714rem 0.285714rem;
}
.catalog-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 1.428571rem;
}
.catalog-results.collapse-enter-active,
.catalog-results.collapse-leave-active {
  max-height: var(--results-height);
}
.catalog-results.collapse-enter-from,
.catalog-results.collapse-leave-to {
  max-height: 0;
}
@media (prefers-reduced-motion: reduce) {
  .catalog-results.collapse-enter-active,
  .catalog-results.collapse-leave-active {
    transition: none;
  }
}
.catalog-note {
  margin-bottom: 1.428571rem;
  font-size: 0.928571rem;
  color: var(--muted-foreground);
}
.local-section {
  margin-top: 1.714286rem;
}
.local-section h2 {
  margin-bottom: 1.428571rem;
  font: 600 1.428571rem var(--font-sans);
}
.empty-state {
  padding: 2.285714rem 1.142857rem;
  text-align: center;
  color: var(--muted-foreground);
  font-size: 1rem;
}
@media (max-width: 1023px) {
  .catalog-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
@media (max-width: 639px) {
  .catalog-grid {
    grid-template-columns: minmax(0, 1fr);
  }
  .catalog-view {
    gap: 0.857143rem;
  }
}
</style>

<style>
.catalog-menu {
  z-index: 202;
  min-width: 14rem;
  max-width: calc(100vw - 1.142857rem);
  padding: 0.285714rem;
  border: 1px solid var(--border);
  border-radius: 0.714286rem;
  background: var(--popover);
  color: var(--popover-foreground);
  box-shadow: var(--shadow-lg);
}
.catalog-menu-item {
  display: flex;
  align-items: center;
  min-height: 3.143rem;
  padding: 0.571429rem 0.857143rem;
  border-radius: 0.428571rem;
  font-size: 1rem;
  cursor: pointer;
  outline: none;
}
.catalog-menu-item[data-highlighted] {
  background: var(--surface-hover);
  outline: 2px solid var(--ring);
  outline-offset: -2px;
}
.catalog-menu-item[data-disabled] {
  opacity: 0.45;
  cursor: default;
}
</style>
