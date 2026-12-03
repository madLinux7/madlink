<script setup lang="ts">
import { computed, shallowRef } from 'vue'
import { PopoverRoot, PopoverTrigger, PopoverPortal, PopoverContent } from 'reka-ui'
import { useI18n } from 'vue-i18n'
import type { MediaSummary } from '@/api/media'
import { bytesToHumanReadable } from '@/utils/bytesToHumanReadable'
const props = defineProps<{ summary: MediaSummary }>()
const { t, locale } = useI18n()
const active = shallowRef<string | null>(null)
const usage = computed(() => props.summary.quota.usage ?? 0)
const denominator = computed(() =>
  Math.max(props.summary.quota.limit ?? usage.value, usage.value, 1),
)
const overQuota = computed(
  () => props.summary.quota.limit !== null && usage.value > props.summary.quota.limit,
)
const segments = computed(() =>
  [
    ...Object.entries(props.summary.categories).map(([key, bytes], index) => ({
      key,
      bytes,
      color: ['#3978b9', '#8c5cbc', '#bc6c34', '#af4d68', '#428c77', '#6d7890'][index],
    })),
    { key: 'reserved', bytes: props.summary.quota.reserved ?? 0, color: '#a18428' },
    { key: 'pending', bytes: props.summary.pending_bytes, color: '#b54949' },
    ...(props.summary.quota.limit !== null
      ? [
          {
            key: 'free',
            bytes: Math.max(0, props.summary.quota.limit - usage.value),
            color: 'var(--muted)',
          },
        ]
      : []),
  ].map((segment) => ({
    ...segment,
    percent: new Intl.NumberFormat(locale.value, {
      style: 'percent',
      maximumFractionDigits: 1,
    }).format(segment.bytes / denominator.value),
    width: `${(segment.bytes / denominator.value) * 100}%`,
  })),
)
function showOnHover(event: PointerEvent, key: string) {
  if (event.pointerType !== 'touch') active.value = key
}
function showOnFocus(event: FocusEvent, key: string) {
  if (event.target instanceof HTMLElement && event.target.matches(':focus-visible'))
    active.value = key
}
function label(key: string) {
  return t(`media.storage_categories.${key}`)
}
</script>
<template>
  <section
    class="card media-storage card--border-heading"
    :aria-label="t('media.storage')"
  >
    <div class="media-storage__heading card-border-heading">
      <h2>{{ t('media.storage') }}</h2>
      <strong
        >{{ bytesToHumanReadable(usage, locale) }} /
        {{
          summary.quota.limit === null
            ? t('media.unlimited')
            : bytesToHumanReadable(summary.quota.limit, locale)
        }}</strong
      >
    </div>
    <Transition name="collapse"
      ><p
        v-if="overQuota"
        class="media-storage__warning"
      >
        {{ t('media.over_quota') }}
      </p></Transition
    >
    <div
      class="media-storage__bar"
      :aria-label="t('media.storage')"
    >
      <template
        v-for="segment in segments"
        :key="segment.key"
      >
        <PopoverRoot
          :open="active === segment.key"
          @update:open="(value) => (active = value ? segment.key : null)"
        >
          <Transition name="collapse"
            ><PopoverTrigger
              v-if="segment.bytes > 0"
              class="media-storage__segment"
              :style="{ width: segment.width, backgroundColor: segment.color }"
              :aria-label="`${label(segment.key)}: ${bytesToHumanReadable(segment.bytes, locale)} (${segment.percent})`"
              @pointerenter="showOnHover($event, segment.key)"
              @pointerleave="active = null"
              @focus="showOnFocus($event, segment.key)"
              @blur="active = null"
          /></Transition>
          <PopoverPortal
            ><Transition name="collapse"
              ><PopoverContent
                class="media-storage__tooltip"
                :side-offset="8"
                :collision-padding="16"
                @open-auto-focus.prevent
                @close-auto-focus.prevent
                >{{ label(segment.key) }}: {{ bytesToHumanReadable(segment.bytes, locale) }} ({{
                  segment.percent
                }})</PopoverContent
              ></Transition
            ></PopoverPortal
          >
        </PopoverRoot>
      </template>
    </div>
    <ul class="media-storage__legend">
      <li
        v-for="segment in segments"
        :key="segment.key"
      >
        <span
          class="media-storage__dot"
          :style="{ backgroundColor: segment.color }"
        />{{ label(segment.key)
        }}<span>{{ bytesToHumanReadable(segment.bytes, locale) }} · {{ segment.percent }}</span>
      </li>
    </ul>
  </section>
</template>
<style scoped>
.media-storage {
  display: grid;
  gap: 16px;
}
.media-storage__heading {
  display: flex;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
}
.media-storage__heading h2 {
  font-size: 16px;
}
.media-storage__bar {
  display: flex;
  height: 24px;
  border-radius: var(--radius-sm);
  background: var(--muted);
}
.media-storage__segment {
  border: 0;
  padding: 0;
  min-width: 0;
  cursor: pointer;
  height: 100%;
}
.media-storage__segment:focus-visible {
  outline: 2px solid var(--foreground);
  outline-offset: 2px;
  z-index: 1;
}
.media-storage__legend {
  list-style: none;
  padding: 0;
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(260px, 100%), 1fr));
  gap: 8px 24px;
  font-size: 13px;
}
.media-storage__legend li {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}
.media-storage__legend li > span:last-child {
  margin-left: auto;
}
.media-storage__dot {
  width: 10px;
  height: 10px;
  border: 1px solid var(--border);
  flex-shrink: 0;
  border-radius: 50%;
}
.media-storage__warning {
  color: var(--destructive);
}
.media-storage__tooltip {
  z-index: 250;
  max-width: calc(100vw - 32px);
  padding: 12px;
  background: var(--popover);
  color: var(--popover-foreground);
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
  box-shadow: var(--shadow-md);
}
</style>
