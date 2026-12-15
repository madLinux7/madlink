<script setup lang="ts">
import type { Component } from 'vue'

withDefaults(
  defineProps<{
    as?: 'div' | 'section' | 'form'
    icon?: Component
    title: string
    description?: string
    grouped?: boolean
    groupAction?: boolean
    labelFor?: string
    tone?: 'warning'
  }>(),
  { as: 'div' },
)
</script>

<template>
  <component
    :is="as"
    class="card card--border-heading"
    :class="tone && `card--${tone}`"
  >
    <div
      v-if="$slots.action || grouped"
      :class="{ 'card-border-heading card-heading-row': $slots.action }"
    >
      <h2
        class="section-title"
        :class="{ 'card-border-heading': !$slots.action }"
      >
        <component
          :is="icon"
          v-if="icon"
          class="section-title__icon"
          :size="20"
          aria-hidden="true"
        />
        <label
          v-if="labelFor"
          :for="labelFor"
          >{{ title }}</label
        >
        <template v-else>{{ title }}</template>
      </h2>
      <div
        v-if="groupAction"
        class="heading-action"
      >
        <slot name="action" />
      </div>
      <slot
        v-else
        name="action"
      />
      <div
        v-if="grouped && description"
        class="section-desc"
      >
        {{ description }}
      </div>
    </div>
    <h2
      v-else
      class="section-title card-border-heading"
    >
      <component
        :is="icon"
        v-if="icon"
        class="section-title__icon"
        :size="20"
        aria-hidden="true"
      />
      {{ title }}
    </h2>
    <div
      v-if="!grouped && description"
      class="section-desc"
    >
      {{ description }}
    </div>
    <slot />
  </component>
</template>

<style scoped>
.heading-action {
  display: flex;
  align-items: center;
  gap: 8px;
}
</style>
