<script setup lang="ts">
import {
  TooltipProvider,
  TooltipRoot,
  TooltipTrigger,
  TooltipPortal,
  TooltipContent,
  TooltipArrow,
  useId,
} from 'reka-ui'
const props = withDefaults(
  defineProps<{
    reason?: string | null
    contentLayer?: number
    // Describe instead of label: the wrapped content keeps naming the control.
    reasonAsDescription?: boolean
  }>(),
  {
    contentLayer: 200,
    reasonAsDescription: false,
  },
)
const descriptionId = useId()
</script>
<template>
  <TooltipProvider :delay-duration="100">
    <TooltipRoot
      :disabled="!reason"
      :delay-duration="100"
    >
      <TooltipTrigger as-child>
        <span
          class="disabled-reason"
          :tabindex="reason ? 0 : undefined"
          :aria-label="(!props.reasonAsDescription && reason) || undefined"
          :aria-describedby="props.reasonAsDescription && reason ? descriptionId : undefined"
        >
          <slot />
          <span
            v-if="props.reasonAsDescription && reason"
            :id="descriptionId"
            hidden
            >{{ reason }}</span
          >
        </span>
      </TooltipTrigger>
      <TooltipPortal>
        <TooltipContent
          class="disabled-reason-tooltip"
          :style="{ zIndex: contentLayer }"
          :side-offset="6"
          :collision-padding="12"
        >
          {{ reason }}
          <TooltipArrow class="disabled-reason-tooltip__arrow" />
        </TooltipContent>
      </TooltipPortal>
    </TooltipRoot>
  </TooltipProvider>
</template>
<style scoped>
.disabled-reason {
  display: inline-flex;
}
.disabled-reason :deep(:disabled) {
  pointer-events: none;
}
.disabled-reason:focus-visible {
  outline: 2px solid var(--primary);
  outline-offset: 4px;
  border-radius: 4px;
}
:global(.disabled-reason-tooltip) {
  z-index: 200;
  max-width: min(320px, calc(100vw - 24px));
  padding: 10px 12px;
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
  background-color: var(--popover, #fff);
  color: var(--popover-foreground, #1a1a1a);
  font-size: 13px;
  box-shadow: 0 6px 24px #0003;
}
:global(.disabled-reason-tooltip__arrow) {
  fill: var(--popover, #fff);
}
</style>
