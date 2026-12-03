<script lang="ts">
import { shallowRef } from 'vue'

const activeNotice = shallowRef<string | null>(null)
</script>

<script setup lang="ts">
import { computed, onBeforeUnmount, useId, useTemplateRef, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { PopoverRoot, PopoverTrigger, PopoverPortal, PopoverContent } from 'reka-ui'
import PagePublishStateIndicator from '@/components/profile/PagePublishStateIndicator.vue'

const props = withDefaults(
  defineProps<{
    label: string
    visible?: boolean
    contentLayer?: number
    truncate?: boolean
    embedded?: boolean
    /** Short text shown instead of the label on phones; the full label stays the accessible name. */
    compactLabel?: string
  }>(),
  { visible: true, contentLayer: 250 },
)

const { t } = useI18n()
const route = useRoute()
const id = useId()
const anchor = useTemplateRef<HTMLElement>('anchor')
let fallbackFocus: HTMLElement | undefined
let navigating = false
const open = computed({
  get: () => activeNotice.value === id,
  set: (value: boolean) => {
    if (value) {
      navigating = false
      activeNotice.value = id
    } else if (activeNotice.value === id) {
      activeNotice.value = null
    }
  },
})

watch(
  () => route.fullPath,
  () => {
    navigating = true
    open.value = false
  },
)

watch(
  () => props.visible,
  (visible) => {
    if (visible || !open.value) return
    const scope = anchor.value?.closest('.card, .legal-list-item, .topbar')
    fallbackFocus = Array.from(
      scope?.querySelectorAll<HTMLElement>(
        'button:not(:disabled), input:not(:disabled), a[href], [tabindex="0"]',
      ) ?? [],
    ).find((element) => !anchor.value?.contains(element) && element.offsetParent !== null)
    open.value = false
  },
)

function restoreFocus(event: Event): void {
  if (!props.visible || navigating || activeNotice.value !== null || !anchor.value?.isConnected) {
    event.preventDefault()
    if (!props.visible && !navigating) fallbackFocus?.focus()
  }
}

onBeforeUnmount(() => {
  navigating = true
  open.value = false
})
</script>

<template>
  <Transition
    v-if="embedded"
    name="collapse"
  >
    <div v-if="visible">
      <slot />
    </div>
  </Transition>
  <PopoverRoot
    v-else
    v-model:open="open"
  >
    <Transition name="collapse">
      <span
        v-if="visible"
        ref="anchor"
        class="legal-notice-anchor"
      >
        <PopoverTrigger
          type="button"
          class="btn btn-ghost legal-notice-trigger"
          :class="{
            'legal-notice-trigger--truncate': truncate,
            'legal-notice-trigger--compact': compactLabel,
          }"
          :aria-label="compactLabel ? label : undefined"
        >
          <PagePublishStateIndicator
            tone="eu"
            aria-hidden="true"
          />
          <span class="legal-notice-label">{{ label }}</span>
          <span
            v-if="compactLabel"
            class="legal-notice-label legal-notice-label--compact"
            aria-hidden="true"
            >{{ compactLabel }}</span
          >
        </PopoverTrigger>
      </span>
    </Transition>
    <PopoverPortal>
      <Transition name="collapse">
        <PopoverContent
          class="legal-notice-content"
          :style="{ zIndex: contentLayer }"
          :side-offset="6"
          :collision-padding="16"
          :aria-label="t('legal.notices')"
          @close-auto-focus="restoreFocus"
        >
          <h3>{{ t('legal.notices') }}</h3>
          <slot />
        </PopoverContent>
      </Transition>
    </PopoverPortal>
  </PopoverRoot>
</template>

<style scoped>
.legal-notice-anchor {
  display: inline-flex;
  min-width: 0;
  max-width: 100%;
}

.legal-notice-trigger {
  max-width: 100%;
  padding-inline: 10px;
  white-space: normal;
  text-align: left;
}

.legal-notice-trigger[data-state='open'] {
  background: var(--muted);
  color: var(--foreground);
}

.legal-notice-label {
  margin-left: 4px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.legal-notice-label--compact {
  display: none;
}

@media (max-width: 567px) {
  .legal-notice-trigger--compact .legal-notice-label {
    display: none;
  }

  .legal-notice-trigger--compact .legal-notice-label--compact {
    display: inline;
  }
}

.legal-notice-trigger:active:not(:disabled) {
  background: var(--surface-hover);
}

.legal-notice-trigger:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 2px;
}

:global(.legal-notice-content) {
  width: min(360px, calc(100vw - 32px));
  max-height: min(60vh, 480px, var(--reka-popover-content-available-height));
  overflow-y: auto;
  padding: 16px;
  background: var(--popover);
  color: var(--popover-foreground);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  box-shadow: var(--shadow-md);
  overflow-wrap: anywhere;
  font-size: 13px;
  line-height: 1.5;
}

:global(.legal-notice-content h3) {
  margin-bottom: 12px;
}
</style>
