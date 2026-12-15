<script setup lang="ts">
import { onMounted, ref, useId, useTemplateRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { ConfigProvider, PinInputInput, PinInputRoot } from 'reka-ui'

const props = withDefaults(
  defineProps<{
    label: string
    length?: number
    readonly?: boolean
    autofocus?: boolean
  }>(),
  { length: 6 },
)
const model = defineModel<string>({ required: true })

const { t } = useI18n()
const labelId = useId()
const root = useTemplateRef<HTMLElement>('root')

// Reka reads each box's accessible name from the nearest ConfigProvider.
const translations = {
  pinInputLabelIndexed: ({ index, total }: { index: number; total: number }) =>
    t('common.code_digit', { index, total }),
}

// One entry per box: a box cleared in the middle leaves a gap that the joined string cannot carry.
const digits = ref<(number | undefined)[]>([])

watch(
  model,
  (value) => {
    if (value !== digits.value.join('')) digits.value = Array.from(value, Number)
  },
  { immediate: true },
)

function update(value: (number | undefined)[]) {
  digits.value = value
  model.value = value.join('')
}

function focus() {
  // No scrolling: the boxes may sit in a container that is still collapsed by its enter transition.
  root.value?.querySelector('input')?.focus({ preventScroll: true })
}

onMounted(() => {
  if (props.autofocus) focus()
})

defineExpose({ focus })
</script>

<template>
  <div
    ref="root"
    class="form-field"
  >
    <span
      :id="labelId"
      class="madlink-dense-label"
      >{{ label }}</span
    >
    <ConfigProvider :translations="translations">
      <PinInputRoot
        :model-value="digits"
        type="number"
        otp
        placeholder="○"
        role="group"
        :aria-labelledby="labelId"
        class="pin-boxes"
        @update:model-value="update"
      >
        <PinInputInput
          v-for="box in length"
          :key="box"
          :index="box - 1"
          :readonly="readonly"
          class="pin-box"
        />
      </PinInputRoot>
    </ConfigProvider>
  </div>
</template>

<style scoped>
.pin-boxes {
  display: flex;
  gap: 8px;
  max-width: 336px;
}

.pin-box {
  flex: 1 1 0;
  min-width: 0;
  padding-inline: 0;
  text-align: center;
}
</style>
