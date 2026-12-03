<script setup lang="ts">
import spinnerUrl from '@/assets/spinner.svg'

defineProps<{ label?: string }>()
</script>

<template>
  <img
    :src="spinnerUrl"
    :alt="label ?? ''"
    :aria-hidden="label ? undefined : true"
    class="madlink-loading-spinner"
  />
</template>

<style scoped>
.madlink-loading-spinner {
  display: block;
  width: var(--loading-spinner-size, 32px);
  height: var(--loading-spinner-size, 32px);
}
</style>
