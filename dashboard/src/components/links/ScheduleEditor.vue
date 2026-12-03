<script setup lang="ts">
import { ref, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  PhCalendarBlank,
  PhCalendarCheck,
  PhCalendarX,
  PhCaretDown,
  PhHourglassMedium,
  PhArrowCounterClockwise,
} from '@phosphor-icons/vue'
import type { Link } from '@/types'
import { useLinkSchedule } from '@/composables/useLinkSchedule'

const props = defineProps<{ link: Partial<Link>; errors?: { start?: string; end?: string } }>()
const emit = defineEmits<{
  update: [data: Partial<Link>]
}>()

const { t } = useI18n()
const expanded = ref(false)
const id = useId()
const { hasSchedule, isScheduleActive } = useLinkSchedule(() => props.link)

function toDatetimeLocal(iso: string | null | undefined): string {
  if (!iso) return ''
  const date = new Date(iso)
  if (!Number.isFinite(date.getTime())) return ''
  const pad = (value: number) => String(value).padStart(2, '0')
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`
}

function fromDatetimeLocal(val: string): string | null {
  if (!val) return null
  const date = new Date(val)
  return Number.isFinite(date.getTime()) ? date.toISOString() : val
}
</script>

<template>
  <div class="schedule-editor">
    <button
      type="button"
      class="schedule-toggle"
      :id="`${id}-toggle`"
      :aria-expanded="expanded"
      :aria-controls="`${id}-fields`"
      @click="expanded = !expanded"
    >
      <span class="schedule-heading">
        <PhHourglassMedium
          v-if="hasSchedule"
          class="schedule-active-icon"
          :class="{ 'schedule-active-icon--success': isScheduleActive }"
          :size="18"
          aria-hidden="true"
        />
        <PhCalendarBlank
          v-else
          :size="18"
          aria-hidden="true"
        />
        <span
          :class="{
            'text-warning': hasSchedule && !isScheduleActive,
            'text-success': isScheduleActive,
          }"
          >{{ t('links.schedule') }}</span
        >
      </span>
      <PhCaretDown
        class="schedule-caret"
        :class="{ 'schedule-caret--expanded': expanded }"
        :size="16"
        aria-hidden="true"
      />
    </button>

    <Transition name="collapse">
      <div
        v-show="expanded"
        :id="`${id}-fields`"
        class="schedule-content"
        role="region"
        :aria-labelledby="`${id}-toggle`"
      >
        <div class="schedule-clip">
          <div class="schedule-fields">
            <div class="form-field">
              <label
                :for="`${id}-start`"
                class="madlink-dense-label"
              >
                {{ t('links.schedule_start') }}
              </label>
              <div class="schedule-input-wrap">
                <PhCalendarCheck
                  class="schedule-field-icon"
                  :size="18"
                  aria-hidden="true"
                />
                <input
                  :id="`${id}-start`"
                  type="datetime-local"
                  :value="toDatetimeLocal(link.schedule_start)"
                  :aria-invalid="Boolean(errors?.start)"
                  :aria-describedby="errors?.start ? `${id}-start-error` : undefined"
                  @change="
                    emit('update', {
                      schedule_start: fromDatetimeLocal(($event.target as HTMLInputElement).value),
                    })
                  "
                />
              </div>
              <Transition name="collapse">
                <p
                  v-if="errors?.start"
                  :id="`${id}-start-error`"
                  class="form-error"
                  role="alert"
                >
                  {{ t(errors.start) }}
                </p>
              </Transition>
            </div>

            <div class="form-field">
              <label
                :for="`${id}-end`"
                class="madlink-dense-label"
              >
                {{ t('links.schedule_end') }}
              </label>
              <div class="schedule-input-wrap">
                <PhCalendarX
                  class="schedule-field-icon"
                  :size="18"
                  aria-hidden="true"
                />
                <input
                  :id="`${id}-end`"
                  type="datetime-local"
                  :value="toDatetimeLocal(link.schedule_end)"
                  :aria-invalid="Boolean(errors?.end)"
                  :aria-describedby="errors?.end ? `${id}-end-error` : undefined"
                  @change="
                    emit('update', {
                      schedule_end: fromDatetimeLocal(($event.target as HTMLInputElement).value),
                    })
                  "
                />
              </div>
              <Transition name="collapse">
                <p
                  v-if="errors?.end"
                  :id="`${id}-end-error`"
                  class="form-error"
                  role="alert"
                >
                  {{ t(errors.end) }}
                </p>
              </Transition>
            </div>
          </div>
          <div class="schedule-actions">
            <button
              type="button"
              class="btn btn-secondary schedule-reset"
              :disabled="!hasSchedule"
              @click="emit('update', { schedule_start: null, schedule_end: null })"
            >
              <PhArrowCounterClockwise
                :size="18"
                aria-hidden="true"
              />
              {{ t('links.schedule_reset') }}
            </button>
          </div>
        </div>
      </div>
    </Transition>
  </div>
</template>

<style scoped>
.schedule-actions {
  display: flex;
  justify-content: flex-end;
  padding: 6px;
}

.schedule-reset {
  min-height: 44px;
  white-space: normal;
}

.schedule-active-icon {
  color: var(--warning);
}

.schedule-active-icon--success {
  color: var(--success);
}

.schedule-editor {
  border-top: 1px solid var(--border);
  padding-top: 8px;
}

.schedule-toggle {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  width: 100%;
  min-height: 44px;
  padding: 8px;
  border-radius: var(--radius-sm);
  font-size: 13px;
  font-weight: 600;
  color: var(--muted-foreground);
  text-align: left;
  transition:
    background 0.15s ease,
    color 0.15s ease;
}

.schedule-toggle:hover,
.schedule-toggle[aria-expanded='true'] {
  color: var(--foreground);
  background: var(--muted);
}

.schedule-toggle:focus-visible,
.schedule-input-wrap input:focus-visible {
  outline: 2px solid var(--primary);
  outline-offset: 3px;
}

.schedule-heading {
  display: inline-flex;
  align-items: center;
  gap: 10px;
}

.schedule-caret {
  flex-shrink: 0;
  transition: transform 0.2s ease;
}

.schedule-caret--expanded {
  transform: rotate(180deg);
}

.schedule-content {
  display: grid;
  grid-template-rows: 1fr;
}

.schedule-clip {
  min-height: 0;
  overflow: hidden;
}

.schedule-fields {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr));
  gap: 12px;
  padding: 12px 6px 6px;
}

.schedule-fields .form-field {
  min-width: 0;
}

.schedule-input-wrap {
  position: relative;
}

.schedule-field-icon {
  position: absolute;
  left: 12px;
  top: 50%;
  transform: translateY(-50%);
  color: var(--muted-foreground);
  pointer-events: none;
}

.schedule-input-wrap input {
  width: 100%;
  min-width: 0;
  min-height: 44px;
  padding-left: 40px;
  background: var(--muted);
  border: 1px solid var(--input);
  border-radius: var(--radius-sm);
}

.schedule-content.collapse-enter-active,
.schedule-content.collapse-leave-active {
  max-height: none;
  transition:
    grid-template-rows 0.2s ease,
    opacity 0.2s ease;
}

.schedule-content.collapse-enter-from,
.schedule-content.collapse-leave-to {
  grid-template-rows: 0fr;
  max-height: none;
  opacity: 0;
}

@media (prefers-reduced-motion: reduce) {
  .schedule-toggle,
  .schedule-caret,
  .schedule-content.collapse-enter-active,
  .schedule-content.collapse-leave-active {
    transition: none;
  }
}
</style>
