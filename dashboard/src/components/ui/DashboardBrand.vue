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
        x="0.5024088"
        y="0.49385595"
        width="31.009001"
        height="31.013361"
        rx="7.7522836"
        fill="#a50036"
        stroke="#0a0a0a"
        stroke-width="1"
      />
      <path
        fill="#fff"
        d="m 27.242187,10.0625 v 14.015625 h -4.375 V 11.65625 H 18.195312 V 24.078125 H 13.804688 V 11.65625 H 9.1328127 v 12.421875 h -4.375 V 7.921875 h 3.609375 l 0.765625,1.3125 2.2812503,-1.3125 h 3.0625 l 2.984374,1.71875 3,-1.71875 h 3.078125 z"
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
