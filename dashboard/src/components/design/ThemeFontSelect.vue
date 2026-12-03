<script setup lang="ts">
import { onMounted } from 'vue'
import { THEME_FONTS, registerThemeFontFaces } from '@/utils/fonts'
import type { ThemeFontGroup } from '@/composables/useThemeFontConfig'
import MadlinkSelectField from '@/components/ui/MadlinkSelectField.vue'

defineProps<{
  id: string
  label: string
  modelValue: string
  placeholder: string
  groups: ThemeFontGroup[]
}>()

onMounted(registerThemeFontFaces)

defineEmits<{
  'update:modelValue': [value: string]
}>()
</script>

<template>
  <MadlinkSelectField
    :id="id"
    :label="label"
    :model-value="modelValue"
    :placeholder="placeholder"
    :groups="
      groups.map((group) => ({
        label: group.label,
        options: group.options.map((option) => ({
          value: option.value,
          label: option.family,
          textStyle: {
            fontFamily: `'${THEME_FONTS[option.value].family}', sans-serif`,
            fontWeight: THEME_FONTS[option.value].fixedWeight ?? 400,
            fontStyle: THEME_FONTS[option.value].style,
            fontSynthesis: 'none',
          },
        })),
      }))
    "
    @update:model-value="$emit('update:modelValue', $event)"
  />
</template>
