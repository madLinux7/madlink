<script setup lang="ts">
const props = defineProps<{
  published?: boolean
  tone?: 'eu'
}>()
</script>

<template>
  <div class="ppsi-container">
    <span
      class="ppsi-heartbeat"
      :class="props.tone === 'eu' ? 'eu' : props.published ? 'published' : 'draft'"
    />
    <span
      class="ppsi-dot"
      :class="props.tone === 'eu' ? 'eu' : props.published ? 'published' : 'draft'"
    />
  </div>
</template>

<style scoped>
.ppsi-container {
  position: relative;
  display: flex;
  align-items: center;
  justify-content: center;
  height: 100%;
  flex-shrink: 0;
}

.ppsi-heartbeat {
  position: absolute;
  background: var(--success);
  border-radius: 40px;
  width: 12px;
  height: 12px;
  opacity: 0.75;
}
.ppsi-heartbeat.published {
  background: var(--success);
  animation: ping 1s cubic-bezier(0, 0, 0.2, 1) infinite;
}
.ppsi-heartbeat.draft {
  background: var(--data-source);
}

.ppsi-dot {
  position: relative;
  background: var(--success);
  border-radius: 40px;
  width: 12px;
  height: 12px;
}
.ppsi-dot.published {
  background: var(--success);
}
.ppsi-dot.draft {
  background: var(--data-source);
}

.ppsi-dot.eu {
  background: var(--eu-surface);
  box-shadow: 0 0 0 1px var(--eu-foreground);
}

.ppsi-heartbeat.eu {
  background: var(--eu-foreground);
  opacity: 0.77;
  animation: ping 1s cubic-bezier(0, 0, 0.2, 1) infinite;
}

@media (prefers-reduced-motion: reduce) {
  .ppsi-heartbeat.eu {
    animation: none;
  }
}

@keyframes ping {
  75%,
  100% {
    transform: scale(2);
    opacity: 0;
  }
}
</style>
