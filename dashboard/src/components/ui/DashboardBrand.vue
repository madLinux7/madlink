<script setup lang="ts">
defineProps<{
  variant: 'mark' | 'lockup'
}>()
</script>

<template>
  <div
    class="dashboard-brand"
    :class="`dashboard-brand--${variant}`"
    :aria-label="variant === 'mark' ? 'madLink' : undefined"
  >
    <svg
      class="dashboard-brand__mark"
      viewBox="0 0 32 32"
      aria-hidden="true"
    >
      <rect
        width="32"
        height="32"
        rx="8"
        fill="var(--primary)"
      />
      <path
        fill="#fff"
        transform="translate(2.9 23.7)"
        d="M 24.890625 -14.015625 L 24.890625 0 L 20.515625 0 L 20.515625 -12.421875 L 15.84375 -12.421875 L 15.84375 0 L 11.453125 0 L 11.453125 -12.421875 L 6.78125 -12.421875 L 6.78125 0 L 2.40625 0 L 2.40625 -16.15625 L 6.015625 -16.15625 L 6.78125 -14.84375 L 9.0625 -16.15625 L 12.125 -16.15625 L 15.109375 -14.4375 L 18.109375 -16.15625 L 21.1875 -16.15625 Z"
      />
    </svg>
  </div>
</template>

<style scoped>
.dashboard-brand {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-family: var(--font-brand);
  font-synthesis: none;
}

.dashboard-brand--mark {
  width: 40px;
  height: 40px;
}

.dashboard-brand__mark {
  width: 40px;
  height: 40px;
  flex: none;
}

.dashboard-brand--lockup {
  flex-direction: column;
  gap: 8px;
}

.dashboard-brand--lockup .dashboard-brand__mark {
  width: 48px;
  height: 48px;
}
</style>
