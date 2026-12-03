<script setup lang="ts">
import { PhCaretDown } from '@phosphor-icons/vue'

import {
  AccordionContent,
  AccordionHeader,
  AccordionItem,
  AccordionRoot,
  AccordionTrigger,
} from 'reka-ui'

withDefaults(
  defineProps<{
    headingTag?: 'h2' | 'h3' | 'h4'
  }>(),
  {
    headingTag: 'h3',
  },
)
const emit = defineEmits<{ 'update:open': [open: boolean] }>()
</script>

<template>
  <AccordionRoot
    type="single"
    collapsible
    @update:model-value="emit('update:open', $event === 'details')"
  >
    <AccordionItem value="details">
      <AccordionHeader
        :as="headingTag"
        class="license-heading"
      >
        <AccordionTrigger class="license-disclosure">
          <span><slot name="title" /></span>
          <PhCaretDown
            :size="18"
            aria-hidden="true"
          />
        </AccordionTrigger>
      </AccordionHeader>
      <Transition name="collapse">
        <AccordionContent class="license-content">
          <slot />
        </AccordionContent>
      </Transition>
    </AccordionItem>
  </AccordionRoot>
</template>

<style scoped>
.license-heading {
  margin: 0;
  font: inherit;
}
.license-content {
  overflow: hidden;
}
.license-content[data-state='open'] {
  animation: accordion-open 160ms ease-out;
}
.license-content[data-state='closed'] {
  animation: accordion-close 160ms ease-out;
}
@keyframes accordion-open {
  from {
    height: 0;
    opacity: 0;
  }
  to {
    height: var(--reka-accordion-content-height);
    opacity: 1;
  }
}
@keyframes accordion-close {
  from {
    height: var(--reka-accordion-content-height);
    opacity: 1;
  }
  to {
    height: 0;
    opacity: 0;
  }
}
.license-disclosure {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  width: 100%;
  padding: 12px 0;
  color: inherit;
  background: transparent;
  border: 0;
  font: inherit;
  text-align: left;
  overflow-wrap: anywhere;
  cursor: pointer;
}
.license-disclosure svg {
  flex-shrink: 0;
  transition: transform var(--transition);
}
.license-disclosure[data-state='open'] svg {
  transform: rotate(180deg);
}
.license-disclosure:focus-visible {
  outline: 2px solid var(--foreground);
  outline-offset: 2px;
}
</style>
