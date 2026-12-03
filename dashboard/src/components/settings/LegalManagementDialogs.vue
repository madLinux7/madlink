<script setup lang="ts">
import {
  DialogRoot,
  DialogPortal,
  DialogOverlay,
  DialogContent,
  DialogTitle,
  DialogDescription,
} from 'reka-ui'
import { useI18n } from 'vue-i18n'
import DialogCloseButton from '@/components/ui/DialogCloseButton.vue'
import type { LegalManagementImpactPage } from '@/api/globalSettings'

const helpOpen = defineModel<boolean>('helpOpen', { required: true })
const impactOpen = defineModel<boolean>('impactOpen', { required: true })
defineProps<{
  pages: LegalManagementImpactPage[]
  helpTrigger: HTMLElement | null
  impactTrigger: HTMLElement | null
}>()
const emit = defineEmits<{ confirm: [] }>()
const { t } = useI18n()
function restoreFocus(event: Event, trigger: HTMLElement | null) {
  event.preventDefault()
  trigger?.focus()
}
</script>
<template>
  <DialogRoot v-model:open="helpOpen">
    <DialogPortal>
      <DialogOverlay class="dialog-overlay" />
      <DialogContent
        class="dialog-content legal-management-dialog"
        @close-auto-focus="restoreFocus($event, helpTrigger)"
      >
        <div class="dialog-header">
          <DialogTitle class="dialog-title">{{ t('global_settings.legal_help_title') }}</DialogTitle
          ><DialogCloseButton @click="helpOpen = false" />
        </div>
        <DialogDescription>{{ t('global_settings.legal_recommended') }}</DialogDescription>
        <br />
        <p>
          <RouterLink
            to="/settings/legal/infrastructure"
            class="legal-path"
          >
            {{ t('global_settings.legal_path') }}
          </RouterLink>
        </p>
        <ul>
          <li>{{ t('global_settings.legal_help_management') }}</li>
          <li>{{ t('global_settings.legal_help_generator') }}</li>
          <li>{{ t('global_settings.legal_help_review') }}</li>
        </ul>
        <p>
          <strong
            >{{ t('global_settings.legal_responsibility') }}
            <a
              class="dialog-reference-link"
              href="https://gdpr.eu"
              target="_blank"
              rel="noopener noreferrer"
              >gdpr.eu</a
            ></strong
          >
        </p>
        <br />
        <p>
          <em>{{ t('global_settings.legal_optional') }}</em>
        </p>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
  <DialogRoot v-model:open="impactOpen">
    <DialogPortal>
      <DialogOverlay class="dialog-overlay" />
      <DialogContent
        class="dialog-content legal-management-dialog"
        @close-auto-focus="restoreFocus($event, impactTrigger)"
      >
        <div class="dialog-header">
          <DialogTitle class="dialog-title">{{
            t('global_settings.legal_disable_title')
          }}</DialogTitle
          ><DialogCloseButton @click="impactOpen = false" />
        </div>
        <DialogDescription>{{ t('global_settings.legal_disable_description') }}</DialogDescription>
        <ol
          v-if="pages.length"
          class="numbered-list"
        >
          <li
            v-for="page in pages"
            :key="page.id"
          >
            {{ page.name }} <em>(/{{ page.slug }})</em>
          </li>
        </ol>
        <p v-else>{{ t('global_settings.legal_impact_empty') }}</p>
        <div class="dialog-actions">
          <button
            type="button"
            class="btn btn-secondary"
            @click="impactOpen = false"
          >
            {{ t('common.cancel') }}</button
          ><button
            type="button"
            class="btn btn-primary"
            @click="emit('confirm')"
          >
            {{ t('common.confirm') }}
          </button>
        </div>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>
<style scoped>
.legal-management-dialog {
  width: 90vw;
  max-width: 560px;
  max-height: 85dvh;
  overflow-y: auto;
  font-size: 14px;
  line-height: 1.5;
}
.dialog-header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
}
.dialog-title {
  margin: 0 0 16px;
  font-size: 18px;
  font-weight: 600;
}
ul {
  padding-left: 22px;
}
ul > li {
  margin-block: 8px;
}
ol {
  margin-block-start: 8px;
}
small {
  display: block;
  overflow-wrap: anywhere;
}
code {
  overflow-wrap: anywhere;
}
.dialog-actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 12px;
  margin-top: 24px;
}
.dialog-actions .btn {
  min-height: 44px;
}
@media (max-width: 480px) {
  .dialog-actions {
    flex-direction: column-reverse;
  }
}

.legal-path {
  font-weight: bold;
  text-decoration: underline;
}
.legal-path:hover {
  cursor: pointer;
}
</style>
