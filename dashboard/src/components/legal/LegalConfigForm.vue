<script setup lang="ts">
import MadlinkSwitch from '@/components/ui/MadlinkSwitch.vue'
import { ref, computed, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { Legal } from '@/types'
import { useLegalStore } from '@/stores/legal'
import LegalPreviewDialog from './LegalPreviewDialog.vue'
import './legalFormActions.css'
import ImprintDetailsFields from './ImprintDetailsFields.vue'

const props = defineProps<{
  legal?: Legal | null
  saving?: boolean
  submitLabel?: string
}>()

const emit = defineEmits<{
  save: [data: Partial<Legal>]
  cancel: []
}>()

const { t } = useI18n()
const disputeSwitchId = useId()

const form = ref<Partial<Legal>>({
  company: null,
  contact_persons: null,
  address: null,
  email: null,
  phone: null,
  vat_id: null,
  additional_info: null,
  dispute_resolution_participating: false,
  dispute_resolution_name: null,
  dispute_resolution_address: null,
  dispute_resolution_url: null,
})

const showPreview = ref(false)
const previewTrigger = ref<HTMLButtonElement | null>(null)
const legalStore = useLegalStore()

function renderPreview(lang: 'de' | 'en'): Promise<string> {
  return legalStore.previewImprint(form.value, lang)
}

const errors = ref<Record<string, string>>({})

watch(
  () => props.legal,
  (legal) => {
    if (legal) {
      form.value = { ...legal }
    } else {
      form.value = {
        company: null,
        contact_persons: null,
        address: null,
        email: null,
        phone: null,
        vat_id: null,
        additional_info: null,
        dispute_resolution_participating: false,
        dispute_resolution_name: null,
        dispute_resolution_address: null,
        dispute_resolution_url: null,
      }
    }
    errors.value = {}
  },
  { immediate: true },
)

const addressLineCount = computed(() => {
  const addr = form.value.address ?? ''
  return addr.split('\n').length
})

const disputeAddressLineCount = computed(() => {
  const addr = form.value.dispute_resolution_address ?? ''
  return addr.split('\n').length
})

function validate(): boolean {
  errors.value = {}

  if (form.value.dispute_resolution_participating) {
    if (!form.value.dispute_resolution_name?.trim())
      errors.value.dispute_resolution_name = t('validation.required')
    if (!form.value.dispute_resolution_address?.trim())
      errors.value.dispute_resolution_address = t('validation.required')
    if (!form.value.dispute_resolution_url?.trim())
      errors.value.dispute_resolution_url = t('validation.required')
  }

  if (addressLineCount.value > 5) {
    errors.value.address = t('legal.max_lines', { max: 5 })
  }

  if (disputeAddressLineCount.value > 5) {
    errors.value.dispute_resolution_address = t('legal.max_lines', { max: 5 })
  }

  return Object.keys(errors.value).length === 0
}

function submit() {
  if (!validate()) return
  emit('save', { ...form.value })
}
</script>

<template>
  <form
    class="v-stack"
    @submit.prevent="submit"
  >
    <!-- Company -->
    <div class="form-group">
      <label class="madlink-dense-label">{{ t('legal.company') }}</label>
      <input
        v-model="form.company"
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

    <!-- Contact persons -->
    <div class="form-group">
      <label class="madlink-dense-label">{{ t('legal.contact_persons') }}</label>
      <textarea
        v-model="form.contact_persons"
        class="form-input form-textarea"
        maxlength="2000"
        rows="3"
        :placeholder="t('legal.contact_persons_placeholder')"
      />
    </div>

    <!-- Address -->
    <div class="form-group">
      <label class="madlink-dense-label">
        {{ t('legal.address') }}
        <span class="form-hint">({{ addressLineCount }} / 5 {{ t('legal.lines') }})</span>
      </label>
      <textarea
        v-model="form.address"
        class="form-input form-textarea"
        :class="{ 'form-input--error': errors.address }"
        maxlength="500"
        rows="4"
        :placeholder="t('legal.address_placeholder')"
      />
      <span
        v-if="errors.address"
        class="form-error"
        >{{ errors.address }}</span
      >
    </div>

    <!-- Email -->
    <div class="form-group">
      <label class="madlink-dense-label">{{ t('legal.email') }}</label>
      <input
        v-model="form.email"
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

    <!-- Phone -->
    <div class="form-group">
      <label class="madlink-dense-label">{{ t('legal.phone') }}</label>
      <input
        v-model="form.phone"
        type="text"
        class="form-input"
        maxlength="50"
        :placeholder="t('legal.phone_placeholder')"
      />
    </div>

    <!-- VAT ID -->
    <div class="form-group">
      <label class="madlink-dense-label">{{ t('legal.vat_id') }}</label>
      <input
        v-model="form.vat_id"
        type="text"
        class="form-input"
        maxlength="50"
        :placeholder="t('legal.vat_id_placeholder')"
      />
    </div>

    <!-- Additional info -->
    <div class="form-group">
      <label class="madlink-dense-label">{{ t('legal.additional_info') }}</label>
      <textarea
        v-model="form.additional_info"
        class="form-input form-textarea"
        maxlength="5000"
        rows="4"
        :placeholder="t('legal.additional_info_placeholder')"
      />
    </div>

    <div class="form-divider" />

    <!-- Dispute resolution toggle -->
    <div class="form-group form-toggle-group">
      <div class="form-toggle-info">
        <label
          :for="disputeSwitchId"
          class="madlink-dense-label"
        >{{ t('legal.dispute_resolution') }}</label>
        <a
          href="https://www.bmjv.de/DE/themen/wege_zum_recht/schlichtung/schlichtung_node.html"
          target="_blank"
          class="form-hint"
          style="text-decoration: underline; width: fit-content"
        >
          {{ t('legal.dispute_resolution_hint') }}
        </a>
      </div>
      <MadlinkSwitch
        :id="disputeSwitchId"
        v-model="form.dispute_resolution_participating"
      />
    </div>

    <!-- Dispute resolution fields (conditional) -->
    <template v-if="form.dispute_resolution_participating">
      <div class="form-group">
        <label class="madlink-dense-label">{{ t('legal.dispute_name') }}</label>
        <input
          v-model="form.dispute_resolution_name"
          type="text"
          class="form-input"
          :class="{ 'form-input--error': errors.dispute_resolution_name }"
          maxlength="255"
          :placeholder="t('legal.dispute_name_placeholder')"
        />
        <span
          v-if="errors.dispute_resolution_name"
          class="form-error"
          >{{ errors.dispute_resolution_name }}</span
        >
      </div>

      <div class="form-group">
        <label class="madlink-dense-label">
          {{ t('legal.dispute_address') }}
          <span class="form-hint">({{ disputeAddressLineCount }} / 5 {{ t('legal.lines') }})</span>
        </label>
        <textarea
          v-model="form.dispute_resolution_address"
          class="form-input form-textarea"
          :class="{ 'form-input--error': errors.dispute_resolution_address }"
          maxlength="500"
          rows="3"
          :placeholder="t('legal.dispute_address_placeholder')"
        />
        <span
          v-if="errors.dispute_resolution_address"
          class="form-error"
          >{{ errors.dispute_resolution_address }}</span
        >
      </div>

      <div class="form-group">
        <label class="madlink-dense-label">{{ t('legal.dispute_url') }}</label>
        <input
          v-model="form.dispute_resolution_url"
          type="url"
          class="form-input"
          :class="{ 'form-input--error': errors.dispute_resolution_url }"
          maxlength="500"
          :placeholder="t('legal.dispute_url_placeholder')"
        />
        <span
          v-if="errors.dispute_resolution_url"
          class="form-error"
          >{{ errors.dispute_resolution_url }}</span
        >
      </div>
    </template>

    <!-- Actions -->
    <ImprintDetailsFields v-model="form" />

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
          {{ saving ? t('common.saving') : (submitLabel ?? t('common.save')) }}
        </button>
      </div>
    </div>
    <LegalPreviewDialog
      v-model:open="showPreview"
      :trigger="previewTrigger"
      :title="t('legal.imprint_title')"
      :render-preview="renderPreview"
    />
  </form>
</template>

<style scoped>
.form-group {
  display: flex;
  flex-direction: column;
  gap: 4px;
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

.form-divider {
  height: 1px;
  background: var(--border);
  margin: 4px 0;
}

.form-toggle-group {
  flex-direction: row;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.form-toggle-info {
  display: flex;
  flex-direction: column;
  gap: 2px;
  flex: 1;
}
</style>
