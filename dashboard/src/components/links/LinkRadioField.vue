<script setup lang="ts">
import type { Component } from 'vue'
import DisabledReasonTooltip from '@/components/ui/DisabledReasonTooltip.vue'
import { RadioGroupRoot, RadioGroupItem, RadioGroupIndicator, type AcceptableValue } from 'reka-ui'

defineProps<{
  icon: Component
  id: string
  label: string
  modelValue: string
  options: { value: string; label: string }[]
  disabledReason?: string | null
}>()
const emit = defineEmits<{ 'update:modelValue': [value: string] }>()

function updateValue(value: AcceptableValue): void {
  if (typeof value === 'string') emit('update:modelValue', value)
}
</script>

<template>
  <div class="form-field">
    <span
      :id="`${id}-label`"
      class="madlink-dense-label"
      >{{ label }}</span
    >
    <DisabledReasonTooltip :reason="disabledReason">
      <div class="link-radio-area">
        <component
          :is="icon"
          class="group-icon"
          :size="18"
          aria-hidden="true"
        />
        <RadioGroupRoot
          :model-value="modelValue"
          :aria-labelledby="`${id}-label`"
          :disabled="Boolean(disabledReason)"
          class="radio-group link-radio-group"
          @update:model-value="updateValue"
        >
          <label
            v-for="option in options"
            :key="option.value"
            class="radio-item link-radio-item"
          >
            <RadioGroupItem
              :value="option.value"
              class="radio-button link-radio-button"
            >
              <RadioGroupIndicator class="radio-indicator" />
            </RadioGroupItem>
            <span
              class="radio-label"
              :class="{ 'is-disabled': disabledReason }"
              >{{ option.label }}</span
            >
          </label>
        </RadioGroupRoot>
      </div>
    </DisabledReasonTooltip>
  </div>
</template>

<style scoped>
.form-field :deep(.disabled-reason) {
  display: flex;
}
.link-radio-area {
  position: relative;
  flex: 1;
  min-width: 0;
}
.group-icon {
  position: absolute;
  left: 12px;
  top: 14px;
  color: var(--muted-foreground);
  pointer-events: none;
}

.link-radio-group {
  flex-direction: row;
  flex-wrap: wrap;
  gap: 8px 20px;
  margin-top: 0;
  padding: 0 12px 0 40px;
  background: var(--muted);
  border: 1px solid var(--input);
  border-radius: var(--radius-sm);
}
.link-radio-item {
  min-height: 44px;
  cursor: pointer;
}
.link-radio-item:has([disabled]) {
  cursor: not-allowed;
}
.link-radio-button {
  flex: 0 0 20px;
}
.link-radio-button:focus-visible {
  outline: 2px solid var(--primary);
  outline-offset: 3px;
}
@media (max-width: 640px) {
  .link-radio-group {
    flex-direction: column;
    gap: 0;
    align-items: flex-start;
  }
}
</style>
