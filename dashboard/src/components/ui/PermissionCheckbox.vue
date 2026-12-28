<script setup lang="ts">
import { PhCheck } from '@phosphor-icons/vue'
import { CheckboxIndicator, CheckboxRoot } from 'reka-ui'

defineProps<{ disabled?: boolean }>()
const model = defineModel<boolean>({ required: true })
</script>

<template>
  <CheckboxRoot
    class="permission-checkbox"
    :model-value="model"
    :disabled="disabled"
    @update:model-value="model = $event === true"
  >
    <CheckboxIndicator class="permission-checkbox__indicator"><PhCheck :size="14" /></CheckboxIndicator>
  </CheckboxRoot>
</template>

<style scoped>
.permission-checkbox {
  display: inline-flex;
  flex-shrink: 0;
  width: 22px;
  height: 22px;
  padding: 0;
  align-items: center;
  justify-content: center;
  vertical-align: middle;
  color: var(--primary-foreground);
  border: 1px solid var(--ring);
  border-radius: 5px;
  background: var(--muted);
  cursor: pointer;
  outline: none;
  transition:
    background-color var(--transition),
    border-color var(--transition),
    box-shadow var(--transition);
}
.permission-checkbox[data-state='checked'] {
  border-color: var(--primary);
  background: var(--primary);
}
.permission-checkbox:focus-visible {
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--primary) 28%, transparent);
}
.permission-checkbox:disabled {
  cursor: not-allowed;
  opacity: 0.5;
}
.permission-checkbox__indicator {
  display: flex;
}
</style>
