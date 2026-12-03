<script setup lang="ts">
import MadlinkSwitch from '@/components/ui/MadlinkSwitch.vue'
import { PhCheck, PhCaretDown, PhHourglassMedium } from '@phosphor-icons/vue'
import { computed, nextTick, onUnmounted, useTemplateRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { CheckboxIndicator, CheckboxRoot } from 'reka-ui'
import { Grip } from '@lucide/vue'
import LinkEditorPanel from './LinkEditorPanel.vue'
import type { DraftLink } from '@/types'
import { useLinkSchedule } from '@/composables/useLinkSchedule'

const props = defineProps<{
  link: DraftLink
  selected: boolean
  pendingDeletion: boolean
  wizardEnabled: boolean
  activation?: number
  expanded: boolean
}>()
const emit = defineEmits<{
  (e: 'saved', isEdit: boolean): void
  (e: 'toggle-visible', value: boolean): void
  (e: 'toggle-selected', value: boolean): void
  (e: 'wizard-complete'): void
  (e: 'activated', sequence: number): void
  (e: 'update:expanded', value: boolean): void
}>()

const { t } = useI18n()
const item = useTemplateRef<HTMLElement>('item')
const disclosure = useTemplateRef<HTMLButtonElement>('disclosure')
let highlight: Animation | undefined

watch(
  () => props.activation,
  async (activation, _, onCleanup) => {
    if (activation === undefined || props.pendingDeletion) return
    let cancelled = false
    onCleanup(() => {
      cancelled = true
    })
    emit('update:expanded', true)
    await nextTick()
    if (cancelled || !item.value || !disclosure.value) return
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches
    disclosure.value.focus({ preventScroll: true })
    disclosure.value.scrollIntoView({
      behavior: reducedMotion ? 'instant' : 'smooth',
      block: 'center',
    })
    highlight?.cancel()
    const accent = getComputedStyle(item.value).getPropertyValue('--primary').trim()
    highlight = item.value.animate(
      [
        { boxShadow: `inset 0 0 0 2px ${accent}` },
        { boxShadow: `inset 0 0 0 2px ${accent}`, offset: reducedMotion ? 1 : 0.2 },
        { boxShadow: 'inset 0 0 0 2px transparent' },
      ],
      { duration: reducedMotion ? 600 : 300, easing: reducedMotion ? 'steps(1, end)' : 'ease-out' },
    )
    emit('activated', activation)
  },
  { immediate: true, flush: 'post' },
)

onUnmounted(() => highlight?.cancel())

const isVisible = computed({
  get: () => props.link.is_visible,
  set: (val) => {
    emit('toggle-visible', val)
  },
})

const { hasSchedule, isScheduleActive } = useLinkSchedule(() => props.link)

const disclosureLabel = computed(() => (props.expanded ? t('links.collapse') : t('links.expand')))

function toggleExpanded() {
  emit('update:expanded', !props.expanded)
}

function toggleSelected(value: boolean | 'indeterminate') {
  emit('toggle-selected', value === true)
}
</script>

<template>
  <div
    ref="item"
    class="link-item"
    :class="{
      'link-item--hidden': !link.is_visible,
      'link-item--pending-delete': pendingDeletion,
    }"
    :title="pendingDeletion ? t('links.pending_delete') : undefined"
  >
    <div class="link-item__summary">
      <CheckboxRoot
        class="link-item__checkbox"
        :model-value="selected"
        :aria-label="t('links.select_link', { title: link.title })"
        @update:model-value="toggleSelected"
      >
        <CheckboxIndicator class="link-item__checkbox-indicator"
          ><PhCheck :size="14"
        /></CheckboxIndicator>
      </CheckboxRoot>

      <div
        class="drag-handle"
        :title="t('links.drag_hint')"
        :aria-label="t('links.drag_hint')"
      >
        <Grip
          :size="20"
          aria-hidden="true"
        />
      </div>

      <button
        ref="disclosure"
        type="button"
        class="link-item__disclosure"
        :disabled="pendingDeletion"
        :aria-expanded="expanded"
        :aria-label="`${disclosureLabel}: ${link.title}`"
        @click="toggleExpanded"
      >
        <span class="link-item__label">
          <span
            class="link-item__title"
            :class="{
              'text-warning': hasSchedule && !isScheduleActive,
              'text-success': isScheduleActive,
            }"
            >{{ link.title }}</span
          >
        </span>
        <PhHourglassMedium
          v-if="hasSchedule"
          class="link-item__schedule-icon"
          :class="{ 'link-item__schedule-icon--active': isScheduleActive }"
          :size="18"
          role="img"
          :aria-label="t('links.schedule_active')"
        />
        <PhCaretDown
          class="link-item__chevron"
          :class="{ 'link-item__chevron--expanded': expanded }"
          :size="18"
          aria-hidden="true"
        />
      </button>

      <div class="link-item__actions">
        <MadlinkSwitch
          v-model="isVisible"
          :disabled="pendingDeletion"
          :aria-label="link.is_visible ? t('links.visible') : t('links.hidden')"
        />
      </div>
    </div>

    <Transition name="collapse">
      <LinkEditorPanel
        v-if="expanded && !pendingDeletion"
        :link="link"
        :wizard-enabled="wizardEnabled"
        @wizard-complete="emit('wizard-complete')"
      />
    </Transition>
  </div>
</template>

<style scoped>
.link-item__schedule-icon {
  color: var(--warning);
  flex-shrink: 0;
}
.link-item__schedule-icon--active {
  color: var(--success);
}

.link-item {
  display: flex;
  flex-direction: column;
  overflow: hidden;
  min-width: 0;
  background: var(--muted);
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
  transition:
    border-color var(--transition),
    box-shadow var(--transition);
}

.link-item:hover,
.link-item--expanded {
  border-color: var(--ring);
}

.link-item--hidden .link-item__title,
.link-item--hidden .drag-handle {
  color: var(--muted-foreground);
}

.link-item.link-item--pending-delete {
  border: 1px dashed var(--destructive);
}

.link-item__summary {
  display: flex;
  align-items: center;
  gap: 10px;
  min-height: 56px;
  padding: 10px 12px;
}

.drag-handle {
  color: var(--muted-foreground);
  cursor: grab;
  flex-shrink: 0;
  line-height: 0;
}

.link-item__checkbox {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 20px;
  height: 20px;
  flex-shrink: 0;
  border: 1px solid var(--input);
  border-radius: 5px;
  color: var(--primary-foreground);
  cursor: pointer;
  transition:
    border-color var(--transition),
    background var(--transition),
    box-shadow var(--transition);
}

.link-item__checkbox[data-state='checked'] {
  border-color: var(--primary);
  background: var(--primary);
}

.link-item__checkbox:focus-visible {
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--primary) 28%, transparent);
}

.link-item__checkbox-indicator {
  font-size: 13px;
  font-weight: 800;
  line-height: 1;
}

.drag-handle:active {
  cursor: grabbing;
}

.link-item__disclosure {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  min-width: 0;
  flex: 1;
  padding: 6px 4px;
  text-align: left;
  border-radius: var(--radius-sm);
}

.link-item__disclosure:hover {
  color: var(--foreground);
  background: var(--surface-hover);
}

.link-item__disclosure:disabled {
  cursor: default;
}

.link-item__label {
  display: flex;
  flex: 1;
  flex-direction: column;
  align-items: flex-start;
  gap: 4px;
  min-width: 0;
}

.link-item__title {
  max-width: 100%;
  min-width: 0;
  overflow: hidden;
  font-size: 14px;
  font-weight: 550;
  white-space: nowrap;
  text-overflow: ellipsis;
}

.link-item__chevron {
  flex-shrink: 0;
  color: var(--muted-foreground);
  transition:
    transform var(--transition-smooth),
    color var(--transition);
}

.link-item__chevron--expanded {
  color: var(--primary);
  transform: rotate(180deg);
}

.link-item__actions {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-shrink: 0;
}

@media (max-width: 640px) {
  .link-item__summary {
    gap: 8px;
    padding-inline: 10px;
  }

  .link-item__actions {
    gap: 2px;
  }
}

/* 44px touch area; the extra margin keeps it clear of the drag handle. */
@media (pointer: coarse) {
  .link-item__checkbox {
    position: relative;
    margin-inline-end: 4px;
  }

  .link-item__checkbox::after {
    content: '';
    position: absolute;
    inset: -12px;
  }
}
</style>
