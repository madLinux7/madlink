<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useThemeStore } from '@/stores/theme'
const props = defineProps<{ name: string; image?: string | null; gradient?: string | null }>()
const { t } = useI18n()
const store = useThemeStore()
const failed = ref(false)
watch(
  () => props.image,
  () => {
    failed.value = false
  },
)
const background = computed(
  () => store.gradients.find((g) => g.value === props.gradient)?.css ?? props.gradient ?? undefined,
)
</script>
<template>
  <div
    class="theme-preview"
    :style="{ backgroundImage: !image ? background : undefined }"
  >
    <img
      v-if="image && !failed"
      :src="image"
      :alt="t('marketplace.preview', { name })"
      width="640"
      height="400"
      @error="failed = true"
    />
    <span
      v-else-if="failed || !background"
      class="preview-empty"
      >{{ t('marketplace.no_preview') }}</span
    >
    <slot />
  </div>
</template>
<style scoped>
.theme-preview {
  position: relative;
  aspect-ratio: 16 / 10;
  overflow: hidden;
  background-color: var(--secondary);
}
.theme-preview img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.preview-empty {
  position: absolute;
  inset: 0;
  display: grid;
  place-content: center;
  padding: 1.142857rem;
  color: var(--secondary-foreground);
  font-size: 0.928571rem;
  text-align: center;
}
</style>
