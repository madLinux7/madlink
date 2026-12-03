<script setup lang="ts">
import type { Component } from 'vue'

defineProps<{
  eyebrow?: string
  icon: Component
  title: string
  description: string
}>()
</script>

<template>
  <header class="page-heading">
    <span
      v-if="eyebrow"
      class="page-heading__eyebrow"
      >{{ eyebrow }}</span
    >
    <h1 class="page-heading__title">
      <component
        :is="icon"
        class="page-heading__icon"
        aria-hidden="true"
      />
      <span>{{ title }}</span>
    </h1>
    <p class="page-heading__description">{{ description }}</p>
  </header>
</template>

<style scoped>
.page-heading {
  padding: 4px 2px 6px;
}

.page-heading__eyebrow {
  display: block;
  margin-bottom: 4px;
  color: var(--primary-text);
  font-size: 12px;
  font-weight: 700;
}

.page-heading__title {
  display: flex;
  align-items: center;
  gap: 0.3em;
  font-family: var(--font-brand);
  color: var(--foreground);
  font-size: clamp(24px, 3vw, 40px);
  font-weight: 700;
  font-synthesis: none;
  letter-spacing: -0.035em;
  line-height: 1.1;
  word-break: normal;
}

.page-heading__icon {
  width: 1em;
  height: 1em;
  flex: 0 0 1em;
}

.page-heading__description {
  /* max-width: 58ch; */
  margin-top: 7px;
  color: var(--muted-foreground);
  font-size: 13px;
}
</style>
