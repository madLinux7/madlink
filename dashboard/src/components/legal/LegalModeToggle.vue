<script setup lang="ts">
import { RadioGroupRoot, RadioGroupItem, RadioGroupIndicator, type AcceptableValue } from 'reka-ui'

type Mode = 'internal' | 'external'

const props = defineProps<{
  modelValue: Mode
}>()
const emit = defineEmits<{
  'update:modelValue': [value: Mode]
}>()

function onValueChange(value: AcceptableValue): void {
  const v = value as string
  if (v === 'internal' || v === 'external') {
    emit('update:modelValue', v)
  }
}
</script>

<template>
  <div class="input-group">
    <RadioGroupRoot
      :model-value="props.modelValue"
      @update:model-value="onValueChange"
      class="radio-group"
      aria-label="Document mode"
    >
      <div class="radio-item">
        <RadioGroupItem
          id="mode-internal"
          value="internal"
          class="radio-button"
        >
          <RadioGroupIndicator class="radio-indicator" />
        </RadioGroupItem>
        <label
          class="radio-label"
          for="mode-internal"
        >
          {{ $t('legal.own_content') }}
        </label>
      </div>
      <div class="radio-item">
        <RadioGroupItem
          id="mode-external"
          value="external"
          class="radio-button"
        >
          <RadioGroupIndicator class="radio-indicator" />
        </RadioGroupItem>
        <label
          class="radio-label"
          for="mode-external"
        >
          {{ $t('legal.external_link') }}
        </label>
      </div>
    </RadioGroupRoot>
  </div>
</template>
