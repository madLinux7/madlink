<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { PopoverClose } from 'reka-ui'
import { RouterLink, type RouteLocationRaw } from 'vue-router'
import type { LegalWarning } from '@/types'
import LegalNoticePopover from './LegalNoticePopover.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import { useAuthStore } from '@/stores/auth'
const props = defineProps<{
  warnings: LegalWarning[]
  infrastructureNotices?: string[]
  embedded?: boolean
  truncate?: boolean
  compact?: boolean
  to?: RouteLocationRaw
}>()
const { t, te } = useI18n()
const auth = useAuthStore()
const deniedOpen = ref(false)
// Above every legal notice popover (max. 250) so the popover can stay open behind the dialog.
const DENIED_DIALOG_LAYER = 260
const canEditInfrastructure = computed(
  () => auth.user?.global_infrastructure_capabilities.edit ?? false,
)

function warningMessage(warning: LegalWarning): string {
  const key = `legal.completeness_codes.${warning.code}`
  const fieldKey = `legal.imprint_fields.${warning.params.field}`
  const fallbackKey = `legal.${warning.params.field}`
  const field = te(fieldKey)
    ? t(fieldKey)
    : te(fallbackKey)
      ? t(fallbackKey)
      : t('legal.completeness_detail')
  if (warning.code === 'service_incomplete' && !warning.params.provider) {
    return t('legal.completeness_codes.service_unnamed_incomplete', {
      category: t(`infrastructure.categories.${warning.params.category}`),
    })
  }
  return te(key)
    ? t(key, { field, provider: warning.params.provider })
    : t('legal.completeness_review')
}

const messages = computed(() => {
  const byText = new Map<string, boolean>()
  for (const warning of props.warnings) {
    byText.set(warningMessage(warning), warning.code === 'service_incomplete')
  }
  for (const notice of props.infrastructureNotices ?? []) {
    byText.set(notice, false)
  }
  return [...byText].map(([text, infrastructure]) => ({ text, infrastructure }))
})
</script>

<template>
  <LegalNoticePopover
    :embedded="embedded"
    :visible="messages.length > 0"
    :label="`${t('legal.notices')} · ${messages.length}`"
    :truncate="truncate"
    :compact-label="compact ? String(messages.length) : undefined"
  >
    <ul class="legal-completeness__list">
      <li
        v-for="message in messages"
        :key="message.text"
      >
        <button
          v-if="message.infrastructure && !canEditInfrastructure"
          type="button"
          class="legal-completeness__link legal-completeness__button"
          @click="deniedOpen = true"
        >
          {{ message.text }}
        </button>
        <PopoverClose
          v-else-if="to || message.infrastructure"
          as-child
        >
          <RouterLink
            :to="message.infrastructure || !to ? { name: 'settings-legal-infrastructure' } : to"
            class="legal-completeness__link"
          >
            {{ message.text }}
          </RouterLink>
        </PopoverClose>
        <template v-else>{{ message.text }}</template>
      </li>
    </ul>
  </LegalNoticePopover>
  <ConfirmDialog
    v-model:open="deniedOpen"
    hide-cancel
    :title="t('legal.infrastructure_denied_title')"
    :description="t('legal.infrastructure_denied')"
    :confirm-text="t('common.ok')"
    :layer="DENIED_DIALOG_LAYER"
    @confirm="deniedOpen = false"
  />
</template>

<style scoped>
.legal-completeness__list {
  margin: 6px 0;
  padding-left: 20px;
}
.legal-completeness__button {
  padding: 0;
  border: 0;
  background: none;
  color: inherit;
  font: inherit;
  text-align: left;
  vertical-align: top;
  cursor: pointer;
}
.legal-completeness__link:hover,
.legal-completeness__link:focus-visible {
  text-decoration: underline;
}
.legal-completeness__hint {
  margin: 6px 0 0;
  color: var(--muted-foreground);
}
</style>
