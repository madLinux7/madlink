<script setup lang="ts">
import BaseToast from '@/components/ui/BaseToast.vue'

defineProps<{
  msg: string
  duration?: number
}>()

const open = defineModel<boolean>('open', { default: false })
</script>

<template>
  <BaseToast
    v-model:open="open"
    variant="success"
    :msg="msg"
    :duration="duration"
  />
</template>
