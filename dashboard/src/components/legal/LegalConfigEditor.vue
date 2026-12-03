<script setup lang="ts">
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { Legal, LegalType } from '@/types'
import { useLegalStore } from '@/stores/legal'
import LegalInfrastructureReviewNotice from './LegalInfrastructureReviewNotice.vue'
import SuccessToast from '@/components/ui/SuccessToast.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
import LegalModeToggle from './LegalModeToggle.vue'
import LegalConfigForm from './LegalConfigForm.vue'
import PrivacyPolicyForm from './PrivacyPolicyForm.vue'
import MarkdownForm from './MarkdownForm.vue'

const props = withDefaults(
  defineProps<{
    legal?: Legal | null
    type: LegalType
    denseCard?: boolean
    showSuccessToast?: boolean
    showNotice?: boolean
  }>(),
  {
    showSuccessToast: true,
    showNotice: true,
  },
)

const emit = defineEmits<{
  saved: [legal: Legal]
  cancel: []
}>()

const { t } = useI18n()
const legalStore = useLegalStore()

const name = ref('')
const mode = ref<'internal' | 'external'>('internal')
const externalUrl = ref('')
const showToast = ref(false)
const showErrorToast = ref(false)
const errors = ref<Record<string, string>>({})

watch(
  () => props.legal,
  (l) => {
    if (l) {
      name.value = l.name ?? ''
      mode.value = l.is_external ? 'external' : 'internal'
      externalUrl.value = l.external_url ?? ''
    } else {
      name.value = ''
      mode.value = 'internal'
      externalUrl.value = ''
    }
    errors.value = {}
  },
  { immediate: true },
)

async function saveExternal() {
  errors.value = {}

  const urlValue = externalUrl.value.trim()
  if (!urlValue) {
    errors.value.external_url = t('validation.required')
  }

  const nameValue = name.value.trim()
  if (!nameValue) {
    errors.value.name = t('validation.required')
  }

  if (urlValue) {
    try {
      new URL(urlValue)
    } catch {
      errors.value.external_url = t('validation.url_invalid')
    }
  }

  if (Object.keys(errors.value).length > 0) return

  await performSave({
    external_url: urlValue,
    content_markdown: null,
    privacy_config: null,
  })
}

async function handleInternalSave(data: Partial<Legal>) {
  errors.value = {}
  const nameValue = name.value.trim()
  if (!nameValue) {
    errors.value.name = t('validation.required')
    return
  }

  await performSave({
    ...data,
    external_url: null,
  })
}

async function performSave(data: Partial<Legal>) {
  try {
    const payload = {
      ...data,
      type: props.type,
      name: name.value.trim(),
    }

    let savedLegal: Legal
    if (props.legal) {
      savedLegal = await legalStore.update(props.legal.id, payload)
    } else {
      savedLegal = await legalStore.create(payload)
    }

    showToast.value = props.showSuccessToast
    emit('saved', savedLegal)
  } catch (error: unknown) {
    showErrorToast.value = true
    const response = (
      error as {
        response?: {
          status?: number
          data?: { errors?: Record<string, unknown> }
        }
      }
    ).response

    if (response?.status === 422) {
      const serverErrors = response.data?.errors
      if (serverErrors) {
        for (const [key, msgs] of Object.entries(serverErrors)) {
          if (Array.isArray(msgs) && msgs.length > 0) {
            errors.value[key] = msgs[0]
          }
        }
      }
    }
  }
}
</script>

<template>
  <div
    class="card legal-config-editor g"
    :class="props.denseCard ? 'dense-card' : ''"
  >
    <ErrorToast
      v-model:open="showErrorToast"
      :msg="t('legal.save_failed')"
    />
    <div class="editor-header">
      <LegalInfrastructureReviewNotice
        v-if="showNotice"
        :key="props.legal?.id"
        :legal="props.legal"
      />
      <div class="form-group">
        <label class="madlink-dense-label">{{ t('legal.name') }}</label>
        <input
          v-model="name"
          type="text"
          class="form-input"
          :class="{ 'form-input--error': errors.name }"
          :placeholder="t('legal.name_placeholder')"
        />
        <span
          v-if="errors.name"
          class="form-error"
          >{{ errors.name }}</span
        >
        <span
          v-else
          class="form-hint"
          >{{ t('legal.name_hint') }}</span
        >
      </div>

      <div class="form-divider" />

      <div
        v-if="!props.legal"
        class="mode-toggle-wrapper"
      >
        <span class="madlink-dense-label">{{ t('legal.document_type') }}</span>

        <LegalModeToggle v-model="mode" />

        <div
          class="form-divider"
          style="margin-top: 12px"
        />
      </div>
    </div>

    <!-- External Link Editor -->
    <div
      v-if="mode === 'external'"
      class="external-editor"
    >
      <div class="form-group">
        <label class="madlink-dense-label">{{ t('legal.url') }}</label>
        <input
          v-model="externalUrl"
          type="url"
          class="form-input"
          :class="{ 'form-input--error': errors.external_url }"
          :placeholder="t('legal.url_placeholder')"
        />
        <span
          v-if="errors.external_url"
          class="form-error"
          >{{ errors.external_url }}</span
        >
      </div>
      <div class="form-actions">
        <button
          type="button"
          class="btn btn-secondary"
          @click="emit('cancel')"
        >
          {{ t('common.cancel') }}
        </button>
        <button
          class="btn btn-primary"
          :disabled="legalStore.saving"
          @click="saveExternal"
        >
          {{ legalStore.saving ? t('common.saving') : t('common.save') }}
        </button>
      </div>
    </div>

    <!-- Internal Editors -->
    <template v-else>
      <LegalConfigForm
        v-if="type === 'imprint'"
        :legal="legal"
        :saving="legalStore.saving"
        @save="handleInternalSave"
        @cancel="emit('cancel')"
      />

      <PrivacyPolicyForm
        v-else-if="type === 'privacy_policy'"
        :legal="legal"
        :saving="legalStore.saving"
        @save="handleInternalSave"
        @cancel="emit('cancel')"
      />

      <MarkdownForm
        v-else
        :legal="legal"
        :saving="legalStore.saving"
        @save="handleInternalSave"
        @cancel="emit('cancel')"
      />
    </template>

    <SuccessToast
      v-model:open="showToast"
      :msg="t('common.legal_saved')"
    />
  </div>
</template>

<style scoped>
.legal-config-editor {
  display: flex;
  flex-direction: column;
  gap: 24px;
}

.editor-header {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.form-group {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.form-input--error,
.form-input--error:hover:not(:focus) {
  border-color: var(--destructive);
}

.form-hint {
  font-size: 11px;
  color: var(--muted-foreground);
}

.form-divider {
  height: 1px;
  background: var(--border);
  margin: 0;
}

.mode-toggle-wrapper {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.form-actions {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
  margin-top: 16px;
}

.external-editor {
  display: flex;
  flex-direction: column;
}
</style>
