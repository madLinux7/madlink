<script setup lang="ts" generic="T = boolean">
import { SwitchRoot, SwitchThumb } from 'reka-ui'

const model = defineModel<T>({ required: true })
defineProps<{
  trueValue?: T
  falseValue?: T
  disabled?: boolean
  large?: boolean
  success?: boolean
}>()
</script>

<template>
  <SwitchRoot
    v-model="model"
    :true-value="trueValue"
    :false-value="falseValue"
    :disabled="disabled"
    class="switch-root"
    :class="{ 'switch-root--large': large, 'switch-root--success': success }"
  >
    <SwitchThumb class="switch-thumb" />
  </SwitchRoot>
</template>

<style scoped>
.switch-root {
  width: 36px;
  height: 20px;
  padding: 0;
  flex-shrink: 0;
  position: relative;
  background-color: var(--switch-track);
  border: 1px solid var(--input);
  border-radius: 9999px;
  cursor: pointer;
  transition: background-color 0.2s, border-color 0.2s;
}

.switch-root[data-state='checked'] {
  background-color: var(--primary);
  border-color: var(--primary);
}

.switch-root--success[data-state='checked'] {
  background-color: var(--success);
  border-color: var(--success);
}

.switch-root:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 2px;
}

.switch-root:disabled {
  cursor: not-allowed;
}

@media (pointer: coarse) {
  .switch-root::after {
    content: '';
    position: absolute;
    inset: -13px -5px;
  }
}

.switch-thumb {
  display: block;
  width: 14px;
  height: 14px;
  background-color: var(--control-knob);
  border-radius: 9999px;
  box-shadow: var(--shadow-sm);
  transition: transform 0.2s;
  transform: translateX(2px);
}

.switch-root[data-state='checked'] .switch-thumb {
  transform: translateX(18px);
}

.switch-root--large {
  width: 42px;
  height: 24px;
}

.switch-root--large:not([data-state='checked']) {
  background-color: var(--border);
  border-color: var(--border);
}

.switch-root--large .switch-thumb {
  width: 20px;
  height: 20px;
}

.switch-root--large[data-state='checked'] .switch-thumb {
  transform: translateX(20px);
}
</style>
