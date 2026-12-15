<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import MadlinkSwitch from '@/components/ui/MadlinkSwitch.vue'
import { PhMinus, PhPlus, PhTrash } from '@phosphor-icons/vue'
import { PhUser } from '@phosphor-icons/vue'
import { computed, useTemplateRef, type ComponentPublicInstance } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  NumberFieldDecrement,
  NumberFieldIncrement,
  NumberFieldInput,
  NumberFieldRoot,
} from 'reka-ui'

import { usePageDraftStore } from '@/stores/pageDraft'
import { useThemeStore } from '@/stores/theme'
import { usePreviewAvatarTarget } from '@/composables/usePreviewLinkNavigation'
import { offValues } from '@/utils/themeConfig'
import MadlinkSlider from '@/components/ui/MadlinkSlider.vue'
import type { AvatarBreakpoint, AvatarConfig } from '@/types'

const { t } = useI18n()
const pageStore = usePageDraftStore()
const themeStore = useThemeStore()
const breakpointIds = new Map<string, number>()
let nextBreakpointId = 1
usePreviewAvatarTarget('avatar-settings', useTemplateRef<ComponentPublicInstance>('card'))

const activeTheme = computed(() => {
  const themes = Array.isArray(themeStore.themes) ? themeStore.themes : []
  return themes.find((theme) => theme.slug === pageStore.page?.theme)
})

const avatarDefaults = computed(() => offValues(activeTheme.value?.default_config).avatar)

const isCustomizable = computed(() => activeTheme.value?.avatar_customizable === true)

function radiusPercentage(value: string | undefined, fallback = 50): number {
  if (value === undefined || !/^(?:[0-9]|[1-4][0-9]|50)%$/.test(value)) {
    return fallback
  }

  return Number.parseInt(value, 10)
}

const themeDefaultRadius = computed(() => {
  const value = avatarDefaults.value['border-radius']
  return radiusPercentage(value)
})

function updateAvatar(update: Partial<AvatarConfig>): void {
  const current = pageStore.page?.theme_config?.avatar ?? {}
  pageStore.patchPage(
    {
      theme_config: {
        ...(pageStore.page?.theme_config ?? {}),
        avatar: { ...current, ...update },
      },
    },
    'immediate',
  )
}

const useCustomAvatar = computed({
  get: () => pageStore.page?.theme_config?.avatar?.custom ?? false,
  set: (value: boolean) => {
    const currentRadius = pageStore.page?.theme_config?.avatar?.['border-radius']
    updateAvatar({
      custom: value,
      ...(value && currentRadius === undefined
        ? { 'border-radius': `${themeDefaultRadius.value}%` }
        : {}),
      ...(value && pageStore.page?.theme_config?.avatar?.breakpoints === undefined
        ? { breakpoints: [...avatarDefaults.value.breakpoints] }
        : {}),
    })
  },
})

const borderRadius = computed({
  get: () => {
    const value = pageStore.page?.theme_config?.avatar?.['border-radius']
    return radiusPercentage(value, themeDefaultRadius.value)
  },
  set: (value: number) => {
    updateAvatar({ 'border-radius': `${value}%` })
  },
})

const breakpoints = computed(
  () => pageStore.page?.theme_config?.avatar?.breakpoints ?? avatarDefaults.value.breakpoints,
)

function breakpointSignature(breakpoint: AvatarBreakpoint): string {
  return `${breakpoint.x}:${breakpoint['max-width']}:${breakpoint['max-height']}`
}

function breakpointKey(breakpoint: AvatarBreakpoint): number {
  const signature = breakpointSignature(breakpoint)
  const existing = breakpointIds.get(signature)
  if (existing !== undefined) return existing

  const id = nextBreakpointId++
  breakpointIds.set(signature, id)
  return id
}

function replaceBreakpoint(index: number, update: Partial<AvatarBreakpoint>): AvatarBreakpoint {
  const current = breakpoints.value[index]
  const replacement = { ...current, ...update }
  const id = breakpointKey(current)
  breakpointIds.delete(breakpointSignature(current))
  breakpointIds.set(breakpointSignature(replacement), id)
  return replacement
}

function availableScreenWidth(preferred: number, excludedIndex: number): number {
  const used = new Set(
    breakpoints.value
      .filter((_, index) => index !== excludedIndex)
      .map((breakpoint) => breakpoint.x),
  )

  for (let candidate = preferred; candidate >= 1; candidate -= 1) {
    if (!used.has(candidate)) return candidate
  }
  for (let candidate = preferred + 1; candidate <= 7680; candidate += 1) {
    if (!used.has(candidate)) return candidate
  }

  return preferred
}

function setBreakpoints(next: AvatarBreakpoint[]): void {
  updateAvatar({ breakpoints: [...next].sort((left, right) => right.x - left.x) })
}

function addBreakpoint(): void {
  if (breakpoints.value.length >= 10) return

  const next = [...breakpoints.value]
  const collisionIndex = next.findIndex((breakpoint) => breakpoint.x === 640)
  if (collisionIndex !== -1) {
    next[collisionIndex] = replaceBreakpoint(collisionIndex, {
      x: availableScreenWidth(639, collisionIndex),
    })
  }

  const added = { x: 640, 'max-width': 200, 'max-height': 200 } as AvatarBreakpoint
  breakpointKey(added)
  setBreakpoints([...next, added])
}

function removeBreakpoint(index: number): void {
  setBreakpoints(breakpoints.value.filter((_, breakpointIndex) => breakpointIndex !== index))
}

function updateBreakpoint(
  index: number,
  key: keyof AvatarBreakpoint,
  value: number | undefined,
): void {
  // A cleared number field emits undefined; keep the previous value.
  if (value === undefined) return
  if (
    key === 'x' &&
    breakpoints.value.some(
      (breakpoint, breakpointIndex) => breakpointIndex !== index && breakpoint.x === value,
    )
  )
    return

  setBreakpoints(
    breakpoints.value.map((breakpoint, breakpointIndex) =>
      breakpointIndex === index ? replaceBreakpoint(index, { [key]: value }) : breakpoint,
    ),
  )
}
</script>

<template>
  <BorderHeadingCard
    ref="card"
    :icon="PhUser"
    :title="t('theme.avatar')"
    :description="t('theme.avatar_desc')"
    v-if="isCustomizable"
    group-action
  >
    <template #action>
      <label
        for="avatar-defaults-switch"
        class="switch-label"
      >
        {{ useCustomAvatar ? t('theme.config_custom') : t('theme.config_standard') }}
      </label>
      <MadlinkSwitch
        id="avatar-defaults-switch"
        v-model="useCustomAvatar"
      />
    </template>

    <Transition name="collapse">
      <div
        v-if="useCustomAvatar"
        class="avatar-controls"
      >
        <span
          id="avatar-border-radius-label"
          class="madlink-dense-label"
        >
          {{ t('theme.avatar_border_radius') }}
        </span>
        <MadlinkSlider
          id="avatar-border-radius"
          v-model="borderRadius"
          labelledby="avatar-border-radius-label"
          :min="0"
          :max="50"
          :step="1"
          suffix="%"
        />

        <div class="breakpoints-heading">
          <span class="madlink-dense-label">{{ t('theme.avatar_breakpoints') }}</span>
          <button
            type="button"
            class="btn btn-secondary breakpoint-add"
            :disabled="breakpoints.length >= 10"
            :aria-label="t('theme.avatar_breakpoint_add')"
            @click="addBreakpoint"
          >
            <PhPlus
              :size="16"
              aria-hidden="true"
            />
            {{ t('theme.avatar_breakpoint_add') }}
          </button>
        </div>

        <Transition
          name="collapse"
          mode="out-in"
        >
          <div
            v-if="breakpoints.length === 0"
            key="empty"
            class="breakpoints-empty"
          >
            {{ t('theme.avatar_breakpoints_empty') }}
          </div>

          <div
            v-else
            key="list"
            class="breakpoints-list"
            v-auto-animate="{ duration: 300 }"
          >
            <div
              v-for="(breakpoint, index) in breakpoints"
              :key="breakpointKey(breakpoint)"
              class="breakpoint-card"
            >
              <div class="breakpoint-grid">
                <div class="number-field-label">
                  <span :id="`avatar-breakpoint-x-${index}`">{{
                    t('theme.avatar_breakpoint_width')
                  }}</span>
                  <NumberFieldRoot
                    :model-value="breakpoint.x"
                    :min="1"
                    :max="7680"
                    :step="1"
                    class="number-field number-field--breakpoint"
                    :aria-labelledby="`avatar-breakpoint-x-${index}`"
                    @update:model-value="updateBreakpoint(index, 'x', $event)"
                  >
                    <NumberFieldDecrement
                      class="number-field__step"
                      :aria-label="t('theme.avatar_breakpoint_decrement')"
                      ><PhMinus :size="14"
                    /></NumberFieldDecrement>
                    <span class="number-field__value">
                      <NumberFieldInput class="number-field__input" />
                      <span class="number-field__unit">px</span>
                    </span>
                    <NumberFieldIncrement
                      class="number-field__step"
                      :aria-label="t('theme.avatar_breakpoint_increment')"
                      ><PhPlus :size="14"
                    /></NumberFieldIncrement>
                  </NumberFieldRoot>
                </div>
                <div class="number-field-label">
                  <span :id="`avatar-breakpoint-max-width-${index}`">{{
                    t('theme.avatar_max_width')
                  }}</span>
                  <NumberFieldRoot
                    :model-value="breakpoint['max-width']"
                    :min="1"
                    :max="4096"
                    class="number-field"
                    :aria-labelledby="`avatar-breakpoint-max-width-${index}`"
                    @update:model-value="updateBreakpoint(index, 'max-width', $event)"
                  >
                    <NumberFieldDecrement
                      class="number-field__step"
                      :aria-label="t('theme.avatar_breakpoint_decrement')"
                      ><PhMinus :size="14"
                    /></NumberFieldDecrement>
                    <span class="number-field__value">
                      <NumberFieldInput class="number-field__input" />
                      <span class="number-field__unit">px</span>
                    </span>
                    <NumberFieldIncrement
                      class="number-field__step"
                      :aria-label="t('theme.avatar_breakpoint_increment')"
                      ><PhPlus :size="14"
                    /></NumberFieldIncrement>
                  </NumberFieldRoot>
                </div>
                <div class="number-field-label">
                  <span :id="`avatar-breakpoint-max-height-${index}`">{{
                    t('theme.avatar_max_height')
                  }}</span>
                  <NumberFieldRoot
                    :model-value="breakpoint['max-height']"
                    :min="1"
                    :max="4096"
                    class="number-field"
                    :aria-labelledby="`avatar-breakpoint-max-height-${index}`"
                    @update:model-value="updateBreakpoint(index, 'max-height', $event)"
                  >
                    <NumberFieldDecrement
                      class="number-field__step"
                      :aria-label="t('theme.avatar_breakpoint_decrement')"
                      ><PhMinus :size="14"
                    /></NumberFieldDecrement>
                    <span class="number-field__value">
                      <NumberFieldInput class="number-field__input" />
                      <span class="number-field__unit">px</span>
                    </span>
                    <NumberFieldIncrement
                      class="number-field__step"
                      :aria-label="t('theme.avatar_breakpoint_increment')"
                      ><PhPlus :size="14"
                    /></NumberFieldIncrement>
                  </NumberFieldRoot>
                </div>
              </div>
              <button
                type="button"
                class="btn-danger-ghost breakpoint-remove"
                :aria-label="t('theme.avatar_breakpoint_remove')"
                @click="removeBreakpoint(index)"
              >
                <PhTrash
                  :size="17"
                  aria-hidden="true"
                />
              </button>
            </div>
          </div>
        </Transition>
      </div>
    </Transition>
  </BorderHeadingCard>
</template>

<style scoped>
.avatar-controls {
  margin-top: 14px;
}

.breakpoints-heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-top: 20px;
}

.breakpoint-add {
  min-height: 32px;
  padding: 5px 10px;
}

.breakpoints-empty {
  margin-top: 10px;
  padding: 18px;
  border: 1px dashed var(--border);
  border-radius: var(--radius-sm);
  color: var(--muted-foreground);
  font-size: 13px;
  text-align: center;
}

.breakpoints-list {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin-top: 10px;
}

.breakpoint-card {
  display: flex;
  align-items: end;
  gap: 8px;
  padding: 12px;
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
  background: var(--secondary);
}

.breakpoint-grid {
  display: grid;
  grid-template-columns: min-content repeat(2, minmax(0, 1fr));
  gap: 10px;
  flex: 1;
  min-width: 0;
}

.number-field-label {
  display: grid;
  gap: 5px;
  min-width: 0;
  color: var(--muted-foreground);
  font-size: 12px;
  font-weight: 600;
}

.number-field {
  display: flex;
  align-items: center;
  min-width: 0;
  overflow: hidden;
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
  background: var(--background);
}

.number-field--breakpoint {
  min-width: 148px;
}

.number-field:focus-within {
  border-color: var(--ring);
  box-shadow: 0 0 0 2px color-mix(in srgb, var(--ring) 20%, transparent);
}

.number-field__value {
  display: flex;
  flex: 1;
  align-items: center;
  justify-content: center;
  min-width: 0;
}

.number-field__input {
  width: 5ch;
  min-width: 0;
  padding: 7px 2px;
  border: 0;
  outline: 0;
  background: transparent;
  color: var(--foreground);
  text-align: center;
}

.number-field__unit {
  display: inline-block;
  width: 2ch;
  color: var(--muted-foreground);
  font-size: 12px;
  text-align: center;
}

.number-field__step {
  display: grid;
  place-items: center;
  align-self: stretch;
  width: 28px;
  flex: 0 0 28px;
  color: var(--muted-foreground);
}

.number-field__step:hover {
  background: var(--surface-hover);
  color: var(--foreground);
}

.breakpoint-remove {
  width: 34px;
  height: 34px;
  flex: 0 0 34px;
}

@media (max-width: 640px) {
  .breakpoint-card {
    align-items: flex-end;
  }

  .breakpoint-grid {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
