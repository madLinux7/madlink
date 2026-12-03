<script setup lang="ts">
import { PhCheck } from '@phosphor-icons/vue'
import { computed, type CSSProperties } from 'vue'

import { PhCaretDown } from '@phosphor-icons/vue'
import {
  SelectContent,
  SelectGroup,
  SelectIcon,
  SelectItem,
  SelectItemIndicator,
  SelectItemText,
  SelectLabel,
  SelectPortal,
  SelectRoot,
  SelectTrigger,
  SelectValue,
  SelectViewport,
} from 'reka-ui'

export interface MadlinkSelectOption {
  value: string
  label: string
  description?: string
  status?: string
  statusActive?: boolean
  disabled?: boolean
  textStyle?: Pick<CSSProperties, 'fontFamily' | 'fontWeight' | 'fontStyle' | 'fontSynthesis'>
}

export interface MadlinkSelectGroup {
  label: string
  options: MadlinkSelectOption[]
}

const props = withDefaults(
  defineProps<{
    id?: string
    label?: string
    modelValue: string
    placeholder: string
    options?: MadlinkSelectOption[]
    groups?: MadlinkSelectGroup[]
    disabled?: boolean
    ariaLabel?: string
    contentLayer?: number
    contentClass?: string
  }>(),
  {
    options: () => [],
    groups: () => [],
  },
)

const selectedTextStyle = computed(
  () =>
    [...props.groups.flatMap((group) => group.options), ...props.options].find(
      (option) => option.value === props.modelValue,
    )?.textStyle,
)
const selectedOption = computed(() =>
  [...props.groups.flatMap((group) => group.options), ...props.options].find(
    (option) => option.value === props.modelValue,
  ),
)

defineEmits<{
  'update:modelValue': [value: string]
}>()
</script>

<template>
  <div class="madlink-select-field">
    <label
      v-if="label"
      class="madlink-dense-label"
      style="margin-bottom: 8px"
      :for="id"
      >{{ label }}
    </label>
    <SelectRoot
      :model-value="modelValue"
      :disabled="disabled"
      @update:model-value="$emit('update:modelValue', $event)"
    >
      <SelectTrigger
        :id="id"
        class="madlink-select-field__trigger"
        :aria-label="ariaLabel"
      >
        <SelectValue
          :placeholder="placeholder"
          :style="selectedTextStyle"
        >
          <slot
            name="value"
            :option="selectedOption"
            >{{ selectedOption?.label ?? placeholder }}</slot
          >
        </SelectValue>
        <SelectIcon class="madlink-select-field__icon"
          ><PhCaretDown
            :size="16"
            aria-hidden="true"
        /></SelectIcon>
      </SelectTrigger>
      <SelectPortal>
        <SelectContent
          class="madlink-select-field__content"
          :class="contentClass"
          :style="contentLayer === undefined ? undefined : { zIndex: contentLayer }"
          position="popper"
          :side-offset="4"
        >
          <SelectViewport class="madlink-select-field__viewport">
            <SelectGroup
              v-for="group in groups"
              :key="group.label"
              class="madlink-select-field__group"
            >
              <SelectLabel class="madlink-select-field__group-label">{{ group.label }}</SelectLabel>
              <SelectItem
                v-for="option in group.options"
                :key="option.value"
                :value="option.value"
                :disabled="option.disabled"
                class="madlink-select-field__item"
              >
                <SelectItemText :style="option.textStyle">
                  <slot
                    name="option"
                    :option="option"
                    >{{ option.label }}</slot
                  >
                </SelectItemText>
                <SelectItemIndicator class="madlink-select-field__indicator"
                  ><PhCheck :size="14"
                /></SelectItemIndicator>
              </SelectItem>
            </SelectGroup>
            <SelectItem
              v-for="option in options"
              :key="option.value"
              :value="option.value"
              :disabled="option.disabled"
              class="madlink-select-field__item"
            >
              <SelectItemText :style="option.textStyle">
                <slot
                  name="option"
                  :option="option"
                  >{{ option.label }}</slot
                >
              </SelectItemText>
              <SelectItemIndicator class="madlink-select-field__indicator"
                ><PhCheck :size="14"
              /></SelectItemIndicator>
            </SelectItem>
          </SelectViewport>
        </SelectContent>
      </SelectPortal>
    </SelectRoot>
  </div>
</template>

<style scoped>
.madlink-select-field {
  display: flex;
  flex-direction: column;
}

.madlink-select-field__trigger {
  display: flex;
  align-items: center;
  justify-content: space-between;
  width: 100%;
  min-height: 40px;
  padding: 0 12px;
  border: 1px solid var(--input);
  border-radius: var(--radius-sm);
  background: var(--muted);
  color: var(--foreground);
  cursor: pointer;
  font: inherit;
}

.madlink-select-field__trigger:hover:not([data-disabled]) {
  border-color: var(--input-hover);
}

.madlink-select-field__trigger[data-disabled] {
  cursor: not-allowed;
  opacity: 0.5;
}

.madlink-select-field__trigger:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 2px;
}

.madlink-select-field__icon {
  display: flex;
  flex-shrink: 0;
  margin-left: 8px;
  color: var(--muted-foreground);
}
</style>

<style>
.madlink-select-field__content {
  z-index: 50;
  width: max-content;
  min-width: var(--reka-select-trigger-width);
  max-width: calc(100vw - 24px);
  max-height: var(--reka-select-content-available-height);
  overflow: hidden;
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  background: var(--popover);
  box-shadow: var(--shadow-lg);
}

.madlink-select-field__viewport {
  padding: 4px;
}

.madlink-select-field__item {
  position: relative;
  display: flex;
  align-items: center;
  min-height: 34px;
  padding: 0 32px 0 10px;
  border-radius: var(--radius-sm);
  cursor: pointer;
  font-size: 14px;
  outline: none;
}

.madlink-select-field__group + .madlink-select-field__group {
  margin-top: 4px;
  padding-top: 4px;
  border-top: 1px solid var(--border);
}

.madlink-select-field__group-label {
  display: block;
  padding: 5px 10px 3px;
  color: var(--muted-foreground);
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}

.madlink-select-field__item[data-highlighted] {
  background: var(--muted);
}

.madlink-select-field__item[data-disabled] {
  cursor: not-allowed;
  opacity: 0.5;
}

.madlink-select-field__indicator {
  position: absolute;
  right: 10px;
  color: var(--primary);
}
</style>
