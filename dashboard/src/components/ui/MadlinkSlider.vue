<script setup lang="ts">
import { computed } from 'vue'
import { SliderRange, SliderRoot, SliderThumb, SliderTrack } from 'reka-ui'

const props = withDefaults(
  defineProps<{
    id: string
    modelValue: number
    min: number
    max: number
    step?: number
    suffix?: string
    disabled?: boolean
    labelledby?: string
  }>(),
  {
    step: 1,
    suffix: '',
    disabled: false,
    labelledby: undefined,
  },
)

const emit = defineEmits<{
  'update:modelValue': [value: number]
}>()

const sliderValue = computed<number[]>({
  get: () => [props.modelValue],
  set: (value) => {
    const nextValue = value[0]
    if (nextValue !== undefined) {
      emit('update:modelValue', nextValue)
    }
  },
})
</script>

<template>
  <div
    class="madlink-slider"
    :class="{ 'madlink-slider--disabled': disabled }"
  >
    <span class="madlink-slider__value">{{ modelValue }}{{ suffix }}</span>
    <SliderRoot
      :id="id"
      v-model="sliderValue"
      class="madlink-slider__root"
      :min="min"
      :max="max"
      :step="step"
      :disabled="disabled"
      :aria-labelledby="labelledby"
    >
      <SliderTrack class="madlink-slider__track">
        <SliderRange class="madlink-slider__range" />
      </SliderTrack>
      <SliderThumb class="madlink-slider__thumb" />
    </SliderRoot>
  </div>
</template>

<style scoped>
.madlink-slider {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.madlink-slider--disabled {
  opacity: 0.5;
}

.madlink-slider__value {
  align-self: flex-end;
  font-size: 12px;
  font-weight: 600;
  color: var(--muted-foreground);
  font-variant-numeric: tabular-nums;
}

.madlink-slider__root {
  position: relative;
  display: flex;
  align-items: center;
  width: 100%;
  height: 20px;
  touch-action: none;
  user-select: none;
}

.madlink-slider__track {
  position: relative;
  flex-grow: 1;
  height: 4px;
  border-radius: 999px;
  background: var(--border);
}

.madlink-slider__range {
  position: absolute;
  height: 100%;
  border-radius: inherit;
  background: var(--primary);
}

.madlink-slider__thumb {
  display: block;
  width: 16px;
  height: 16px;
  border-radius: 50%;
  background: var(--foreground);
  box-shadow: 0 1px 4px rgb(0 0 0 / 20%);
  cursor: grab;
}

.madlink-slider--disabled .madlink-slider__thumb {
  cursor: not-allowed;
}

.madlink-slider__thumb:focus-visible {
  outline: 2px solid var(--primary);
  outline-offset: 3px;
}
</style>
