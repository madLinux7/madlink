<script setup lang="ts">
import type { Section } from '@/types'
import { DialogRoot, DialogPortal, DialogOverlay, DialogContent } from 'reka-ui'
import SideNavContent from './SideNavContent.vue'

const props = defineProps<{
  section: Section
  mode: 'page' | 'global'
  isMobile: boolean
  returnFocus?: HTMLButtonElement | null
}>()

const open = defineModel<boolean>('open')

function restoreTriggerFocus(event: Event): void {
  if (props.returnFocus?.isConnected) {
    event.preventDefault()
    props.returnFocus.focus()
  }
}
</script>

<template>
  <nav
    class="side-nav"
    v-if="!isMobile"
  >
    <SideNavContent
      :section="section"
      :mode="mode"
    />
  </nav>

  <DialogRoot
    v-else
    v-model:open="open"
  >
    <DialogPortal>
      <DialogOverlay class="side-nav-overlay" />
      <DialogContent
        id="mobile-navigation"
        class="side-nav-content-dialog"
        :aria-describedby="undefined"
        @close-auto-focus="restoreTriggerFocus"
      >
        <SideNavContent
          :section="section"
          :mode="mode"
          @navigated="open = false"
        />
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>

<style scoped>
.side-nav {
  width: var(--nav-width-desktop);
  flex-shrink: 0;
  color: var(--sidebar-foreground);
  background: var(--sidebar);
  border: 1px solid var(--panel-border);
  display: flex;
  flex-direction: column;
  align-items: center;
  height: 100%;
  margin-right: 20px;
  border-radius: var(--radius-md);
}

@media (min-width: 568px) and (max-width: 768px) {
  .side-nav {
    margin-right: 0;
    border-radius: var(--radius-md) 0 var(--radius-md) var(--radius-md);
    width: var(--nav-width-mobile);
  }
}

.side-nav-overlay {
  position: fixed;
  inset: 0;
  background: var(--overlay);
  z-index: 40;
}

.side-nav-overlay[data-state='open'] {
  animation: overlayShow 0.3s cubic-bezier(0.16, 1, 0.3, 1);
}

.side-nav-overlay[data-state='closed'] {
  animation: overlayHide 0.3s cubic-bezier(0.16, 1, 0.3, 1);
}

.side-nav-content-dialog {
  display: flex;
  flex-direction: column;
  position: fixed;
  top: 0;
  left: 0;
  bottom: 0;
  width: var(--nav-width-desktop);
  max-width: calc(100vw - 24px);
  color: var(--sidebar-foreground);
  background: var(--sidebar);
  border-right: 1px solid var(--panel-border);
  z-index: 50;
  box-shadow: var(--shadow-lg);
}

.side-nav-content-dialog :deep(.side-nav-content) {
  flex: 1;
  min-height: 0;
  height: auto;
  width: 100%;
}

.side-nav-content-dialog[data-state='open'] {
  animation: contentShow 0.3s cubic-bezier(0.16, 1, 0.3, 1);
}

.side-nav-content-dialog[data-state='closed'] {
  animation: contentHide 0.3s cubic-bezier(0.16, 1, 0.3, 1);
}

@keyframes overlayShow {
  from {
    opacity: 0;
  }
  to {
    opacity: 1;
  }
}

@keyframes overlayHide {
  from {
    opacity: 1;
  }
  to {
    opacity: 0;
  }
}

@keyframes contentShow {
  from {
    transform: translateX(-100%);
  }
  to {
    transform: translateX(0);
  }
}

@keyframes contentHide {
  from {
    transform: translateX(0);
  }
  to {
    transform: translateX(-100%);
  }
}
</style>
