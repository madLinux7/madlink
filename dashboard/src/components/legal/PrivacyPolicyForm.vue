<script setup lang="ts">
import { PhUser } from '@phosphor-icons/vue'
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import type { Legal, PrivacyConfig } from '@/types'
import { getFeatures } from '@/api/globalSettings'
import MadlinkSelectField from '@/components/ui/MadlinkSelectField.vue'
import { useRoute } from 'vue-router'
import { useLegalStore } from '@/stores/legal'
import LegalPreviewDialog from './LegalPreviewDialog.vue'
import './legalFormActions.css'

const props = defineProps<{
  legal?: Legal | null
  saving?: boolean
}>()

const emit = defineEmits<{
  save: [data: Partial<Legal>]
  cancel: []
}>()

const { t } = useI18n()

const dsbStatusOptions = computed(() => [
  { value: 'appointed', label: t('legal.dsb_appointed') },
  { value: 'not_appointed', label: t('legal.dsb_not_appointed') },
])

function setDsbStatus(value: string) {
  if (value === 'appointed' || value === 'not_appointed') {
    config.value.dsb_status = value
  }
}

const config = ref<PrivacyConfig>({
  company: '',
  address: '',
  email: '',
  dsb_status: 'not_appointed',
  dsb_contact: '',
  additional_processing: '',
})

const infrastructureActive = ref<boolean | null>(null)
onMounted(async () => {
  try {
    infrastructureActive.value = (await getFeatures()).central_legal_text_management
  } catch {
    infrastructureActive.value = null
  }
})
const errors = ref<Record<string, string>>({})

watch(
  () => props.legal,
  (l) => {
    if (l && !l.is_external) {
      const cfg = l.privacy_config ?? {}
      config.value = {
        company: cfg.company ?? l.company ?? '',
        address: cfg.address ?? l.address ?? '',
        email: cfg.email ?? l.email ?? '',
        dsb_status: cfg.dsb_status ?? 'not_appointed',
        dsb_contact: cfg.dsb_contact ?? '',
        additional_processing: cfg.additional_processing ?? '',
      }
    } else {
      config.value = {
        company: '',
        address: '',
        email: '',
        dsb_status: 'not_appointed',
        dsb_contact: '',
        additional_processing: '',
      }
    }
    errors.value = {}
  },
  { immediate: true },
)

function submit() {
  errors.value = {}
  if (!config.value.company?.trim()) errors.value.company = t('validation.required')
  if (!config.value.address?.trim()) errors.value.address = t('validation.required')
  if (!config.value.email?.trim()) errors.value.email = t('validation.required')
  if (Object.keys(errors.value).length > 0) return

  emit('save', {
    company: config.value.company,
    address: config.value.address,
    email: config.value.email,
    privacy_config: config.value,
  })
}

const showPreview = ref(false)
const previewTrigger = ref<HTMLButtonElement | null>(null)
const route = useRoute()
const legalStore = useLegalStore()

function renderPreview(lang: 'de' | 'en'): Promise<string> {
  const slug = route.params.slug
  return legalStore.previewPrivacy(config.value, lang, typeof slug === 'string' ? slug : undefined)
}
</script>

<template>
  <form
    class="v-stack"
    @submit.prevent="submit"
  >
    <div>
      <div class="section-title">
        <PhUser
          class="section-title__icon"
          :size="20"
          aria-hidden="true"
        />
        {{ t('legal.responsible_person') }}
      </div>
      <div class="form-grid">
        <div class="form-group">
          <label class="madlink-dense-label">{{ t('legal.company') }}</label>
          <input
            v-model="config.company"
            type="text"
            class="form-input"
            :class="{ 'form-input--error': errors.company }"
            maxlength="255"
            :placeholder="t('legal.company_placeholder')"
          />
          <span
            v-if="errors.company"
            class="form-error"
            >{{ errors.company }}</span
          >
        </div>
        <div class="form-group">
          <label class="madlink-dense-label">{{ t('legal.email') }}</label>
          <input
            v-model="config.email"
            type="email"
            class="form-input"
            :class="{ 'form-input--error': errors.email }"
            maxlength="255"
            :placeholder="t('legal.email_placeholder')"
          />
          <span
            v-if="errors.email"
            class="form-error"
            >{{ errors.email }}</span
          >
        </div>
      </div>
      <div class="form-group">
        <label class="madlink-dense-label">{{ t('legal.address') }}</label>
        <textarea
          v-model="config.address"
          class="form-input form-textarea"
          :class="{ 'form-input--error': errors.address }"
          maxlength="500"
          rows="3"
          :placeholder="t('legal.address_placeholder')"
        />
        <span
          v-if="errors.address"
          class="form-error"
          >{{ errors.address }}</span
        >
      </div>
    </div>

    <Transition name="collapse"
      ><p
        v-if="infrastructureActive"
        class="form-hint"
      >
        {{ t('legal.infrastructure_shared') }}
      </p></Transition
    >
    <div class="form-group">
      <MadlinkSelectField
        id="privacy-dsb-status"
        :model-value="config.dsb_status ?? 'not_appointed'"
        :options="dsbStatusOptions"
        :label="t('legal.dsb_status')"
        :placeholder="t('legal.dsb_not_appointed')"
        :content-layer="202"
        @update:model-value="setDsbStatus"
      />
    </div>
    <Transition name="collapse">
      <div
        v-if="config.dsb_status === 'appointed'"
        class="form-group"
      >
        <label
          class="madlink-dense-label"
          for="privacy-dsb-contact"
          >{{ t('legal.dsb_contact') }}</label
        >
        <textarea
          id="privacy-dsb-contact"
          v-model="config.dsb_contact"
          class="form-input form-textarea"
          maxlength="2000"
          rows="3"
        />
      </div>
    </Transition>
    <div class="form-group">
      <label
        class="madlink-dense-label"
        for="privacy-additional"
        >{{ t('legal.additional_processing') }}</label
      >
      <textarea
        id="privacy-additional"
        v-model="config.additional_processing"
        class="form-input form-textarea"
        maxlength="10000"
        rows="4"
        aria-describedby="privacy-additional-help"
      />
      <p
        id="privacy-additional-help"
        class="form-hint"
      >
        {{ t('legal.additional_processing_help') }}
      </p>
    </div>

    <p class="form-hint">{{ t('legal.privacy_responsibility') }}</p>

    <div class="legal-form-actions">
      <button
        type="button"
        ref="previewTrigger"
        :data-legal-preview-open="showPreview ? '' : undefined"
        class="btn btn-secondary legal-form-actions__preview"
        @click="showPreview = true"
      >
        {{ t('nav.preview') }}
      </button>
      <div class="legal-form-actions__submit">
        <button
          type="button"
          class="btn btn-secondary"
          @click="emit('cancel')"
        >
          {{ t('common.cancel') }}
        </button>
        <button
          type="submit"
          class="btn btn-primary"
          :disabled="saving"
        >
          {{ saving ? t('common.saving') : t('common.save') }}
        </button>
      </div>
    </div>

    <LegalPreviewDialog
      v-model:open="showPreview"
      :trigger="previewTrigger"
      :title="t('legal.privacy_title')"
      :render-preview="renderPreview"
    />
  </form>
</template>

<style scoped>
.form-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
}

@media (max-width: 600px) {
  .form-grid {
    grid-template-columns: 1fr;
  }
}

.form-group {
  display: flex;
  flex-direction: column;
  gap: 4px;
  margin-bottom: 12px;
}

.form-input--error,
.form-input--error:hover:not(:focus) {
  border-color: var(--destructive);
}

.form-textarea {
  resize: vertical;
  min-height: 60px;
}

.form-error {
  font-size: 11px;
  color: var(--destructive);
}
</style>
