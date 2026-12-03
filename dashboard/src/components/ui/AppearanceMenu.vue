<script setup lang="ts">
import { PhCheck } from '@phosphor-icons/vue'
import { Laptop, Moon, Sun } from '@lucide/vue'

import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger } from 'reka-ui'
import { useAppearance, type AppearancePreference } from '@/composables/useAppearance'

withDefaults(
  defineProps<{
    showLabel?: boolean
  }>(),
  {
    showLabel: false,
  },
)

const { t } = useI18n()
const { preference, resolvedAppearance, setAppearance } = useAppearance()
const isOpen = ref(false)

const options: AppearancePreference[] = ['system', 'light', 'dark']
const currentLabel = computed(() => t(`appearance.${preference.value}`))

function selectAppearance(nextPreference: AppearancePreference): void {
  setAppearance(nextPreference)
  isOpen.value = false
}
</script>

<template>
  <PopoverRoot v-model:open="isOpen">
    <PopoverTrigger as-child>
      <button
        type="button"
        class="appearance-trigger"
        :class="{ 'appearance-trigger--labelled': showLabel }"
        :title="`${t('appearance.title')}: ${currentLabel}`"
        :aria-label="`${t('appearance.title')}: ${currentLabel}`"
      >
        <span class="appearance-trigger__content">
          <span
            class="appearance-trigger__icon"
            aria-hidden="true"
          >
            <Sun v-if="resolvedAppearance === 'light'" />
            <Moon v-else />
          </span>
          <span
            v-if="showLabel"
            class="appearance-trigger__label"
            >{{ t('appearance.title') }}</span
          >
        </span>
      </button>
    </PopoverTrigger>

    <PopoverPortal>
      <PopoverContent
        class="appearance-popover"
        side="right"
        align="end"
        :side-offset="8"
        :collision-padding="12"
      >
        <div class="appearance-popover__title">{{ t('appearance.title') }}</div>
        <button
          v-for="option in options"
          :key="option"
          type="button"
          class="appearance-option"
          :class="{ 'appearance-option--active': preference === option }"
          :aria-pressed="preference === option"
          @click="selectAppearance(option)"
        >
          <span
            class="appearance-option__icon"
            aria-hidden="true"
          >
            <Laptop v-if="option === 'system'" />
            <Sun v-else-if="option === 'light'" />
            <Moon v-else />
          </span>
          <span>{{ t(`appearance.${option}`) }}</span>
          <PhCheck
            v-if="preference === option"
            class="appearance-option__check"
            :size="16"
            aria-hidden="true"
          />
        </button>
      </PopoverContent>
    </PopoverPortal>
  </PopoverRoot>
</template>

<style scoped>
.appearance-trigger {
  width: 36px;
  height: 36px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  color: var(--muted-foreground);
  border: 1px solid transparent;
  border-radius: var(--radius-sm);
  transition:
    color var(--transition),
    background var(--transition),
    border-color var(--transition);
}

.appearance-trigger:hover,
.appearance-trigger[data-state='open'] {
  color: var(--foreground);
  background: var(--secondary);
  border-color: var(--border);
}

.appearance-trigger--labelled {
  width: 100%;
  height: 40px;
  border: 0;
}

.appearance-trigger__content {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
}

.appearance-trigger--labelled .appearance-trigger__content {
  width: 100%;
  justify-content: flex-start;
  padding-inline: 8px;
}

.appearance-trigger__icon {
  width: 18px;
  height: 18px;
  display: grid;
  place-items: center;
  flex: 0 0 18px;
  overflow: hidden;
}

.appearance-trigger__icon svg {
  width: 18px;
  height: 18px;
  fill: none;
  stroke: currentColor;
  stroke-width: 1.8;
  stroke-linecap: round;
  stroke-linejoin: round;
}

.appearance-trigger__label {
  font-size: 14px;
}

.appearance-trigger--labelled .appearance-trigger__icon,
.appearance-trigger--labelled .appearance-trigger__icon svg {
  width: 20px;
  height: 20px;
  flex-basis: 20px;
}
</style>

<style>
.appearance-popover {
  width: 184px;
  padding: 6px;
  color: var(--popover-foreground);
  background: var(--popover);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  box-shadow: var(--shadow-lg);
  z-index: 1000;
}

.appearance-popover__title {
  padding: 6px 8px 7px;
  color: var(--muted-foreground);
  font-size: 11px;
  font-weight: 650;
}

.appearance-option {
  width: 100%;
  min-height: 34px;
  display: flex;
  align-items: center;
  gap: 9px;
  padding: 6px 8px;
  color: var(--popover-foreground);
  border-radius: var(--radius-sm);
  font-size: 13px;
  text-align: left;
}

.appearance-option:hover,
.appearance-option--active {
  background: var(--secondary);
}

.appearance-option--active {
  color: var(--secondary-foreground);
}

.appearance-option__icon {
  width: 16px;
  height: 16px;
  display: grid;
  place-items: center;
}

.appearance-option__icon svg {
  width: 16px;
  height: 16px;
  fill: none;
  stroke: currentColor;
  stroke-width: 1.8;
  stroke-linecap: round;
  stroke-linejoin: round;
}

.appearance-option__check {
  margin-left: auto;
  color: currentColor;
  font-size: 12px;
  font-weight: 700;
}
</style>
