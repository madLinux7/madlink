<script setup lang="ts">
import { PhWarning } from '@phosphor-icons/vue'
import { computed } from 'vue'
import {
  DialogContent,
  DialogDescription,
  DialogOverlay,
  DialogPortal,
  DialogRoot,
  DialogTitle,
} from 'reka-ui'

import { useI18n } from 'vue-i18n'
import { usePageDraftStore } from '@/stores/pageDraft'
import { usePageStore } from '@/stores/page'
import DialogCloseButton from '@/components/ui/DialogCloseButton.vue'

const { t } = useI18n()
const draft = usePageDraftStore()
const pageStore = usePageStore()
const open = computed({
  get: () => draft.conflict !== null,
  set: (value) => {
    if (!value) draft.clearConflict()
  },
})
const sectionLabels: Record<string, string> = {
  profile: 'dialog.conflict.sections.profile',
  design: 'dialog.conflict.sections.design',
  support: 'dialog.conflict.sections.support',
  links: 'dialog.conflict.sections.links',
  legal: 'dialog.conflict.sections.legal',
}

async function reload(): Promise<void> {
  const slug = pageStore.page?.slug
  if (slug) await pageStore.fetch(slug)
}

async function skipAffected(): Promise<void> {
  const affected = draft.conflict?.domains ?? []
  const clean = draft.dirtyDomains.filter((domain) => !affected.includes(domain))
  try {
    if (clean.length) await draft.save({ domains: clean })
    await reload()
  } catch {
    /* A newer conflict remains available in this dialog. */
  }
}

async function forceOverwrite(): Promise<void> {
  try {
    await draft.save({ force: true })
  } catch {
    /* Keep the conflict visible. */
  }
}
</script>

<template>
  <DialogRoot v-model:open="open">
    <DialogPortal>
      <DialogOverlay class="dialog-overlay" />
      <DialogContent class="dialog-content conflict-dialog">
        <div class="conflict-dialog__header">
          <div
            class="conflict-dialog__icon"
            aria-hidden="true"
          >
            <PhWarning :size="20" />
          </div>
          <div class="conflict-dialog__heading">
            <DialogTitle class="conflict-dialog__title">{{
              t('dialog.conflict.title')
            }}</DialogTitle>
            <DialogDescription class="conflict-dialog__description">
              {{ t('dialog.conflict.description') }}
            </DialogDescription>
          </div>
          <DialogCloseButton
            :aria-label="t('common.cancel')"
            @click="draft.clearConflict"
          />
        </div>

        <div class="conflict-dialog__body">
          <p class="conflict-dialog__label">{{ t('dialog.conflict.affected') }}</p>
          <ol class="numbered-list conflict-dialog__sections">
            <li
              v-for="domain in draft.conflict?.domains"
              :key="domain"
            >
              {{ t(sectionLabels[domain] ?? domain) }}
            </li>
          </ol>
        </div>

        <p class="conflict-dialog__question">{{ t('dialog.conflict.question') }}</p>

        <div class="conflict-dialog__footer">
          <button
            class="btn btn-secondary"
            type="button"
            :disabled="draft.saving"
            @click="skipAffected"
          >
            {{ t('dialog.conflict.skip') }}
          </button>
          <button
            class="btn btn-secondary"
            type="button"
            :disabled="draft.saving"
            @click="reload"
          >
            {{ t('dialog.conflict.discard') }}
          </button>
          <button
            class="btn btn-danger"
            type="button"
            :disabled="draft.saving"
            @click="forceOverwrite"
          >
            {{ t('dialog.conflict.force') }}
          </button>
          <button
            class="btn btn-ghost"
            type="button"
            :disabled="draft.saving"
            @click="draft.clearConflict"
          >
            {{ t('dialog.conflict.cancel') }}
          </button>
        </div>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>

<style scoped>
.conflict-dialog {
  width: min(90vw, 600px);
  padding: 24px;
}

.conflict-dialog__header {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  margin-bottom: 24px;
}

.conflict-dialog__icon {
  display: grid;
  flex: 0 0 36px;
  width: 36px;
  height: 36px;
  place-items: center;
  color: var(--destructive);
  background: color-mix(in srgb, var(--destructive) 14%, transparent);
  border-radius: 50%;
}

.conflict-dialog__heading {
  flex: 1;
  min-width: 0;
}

.conflict-dialog__title {
  margin-bottom: 6px;
  font-size: 18px;
  font-weight: 650;
}

.conflict-dialog__description,
.conflict-dialog__question {
  color: var(--muted-foreground);
  font-size: 14px;
  line-height: 1.5;
}

.conflict-dialog__body {
  padding: 16px;
  background: var(--secondary);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
}

.conflict-dialog__label {
  margin: 0 0 10px;
  color: var(--muted-foreground);
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
}

.conflict-dialog__sections {
  font-size: 13px;
  font-weight: 600;
}

.conflict-dialog__question {
  margin: 16px 0 0;
}

.conflict-dialog__footer {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  margin-top: 16px;
}

@media (max-width: 560px) {
  .conflict-dialog__footer {
    align-items: stretch;
    flex-direction: column-reverse;
  }

  .conflict-dialog__footer .btn {
    width: 100%;
    justify-content: center;
  }
}
</style>
