<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { Legal } from '@/types'
import MadlinkSelectField from '@/components/ui/MadlinkSelectField.vue'
const model = defineModel<Partial<Legal>>({ required: true })
const { t } = useI18n()
const operatorOptions = computed(() =>
  ['unknown', 'natural_person', 'legal_entity'].map((value) => ({
    value,
    label: t(`legal.operator_options.${value}`),
  })),
)
const applicabilityOptions = computed(() =>
  ['unknown', 'yes', 'no'].map((value) => ({
    value,
    label: t(`legal.applicability_options.${value}`),
  })),
)
type Flag = 'register_required' | 'supervision_required' | 'regulated_profession'
type TextField =
  | 'legal_form'
  | 'representative'
  | 'register_type'
  | 'register_court'
  | 'register_number'
  | 'supervisory_authority'
  | 'professional_chamber'
  | 'professional_title'
  | 'professional_country'
  | 'professional_rules'
  | 'professional_rules_url'
const groups: { flag: Flag; fields: TextField[] }[] = [
  { flag: 'register_required', fields: ['register_type', 'register_court', 'register_number'] },
  { flag: 'supervision_required', fields: ['supervisory_authority'] },
  {
    flag: 'regulated_profession',
    fields: [
      'professional_chamber',
      'professional_title',
      'professional_country',
      'professional_rules',
      'professional_rules_url',
    ],
  },
]
const entityFields: TextField[] = ['legal_form', 'representative']
function setOperator(value: string) {
  model.value.operator_type = value === 'natural_person' || value === 'legal_entity' ? value : null
}
function setFlag(flag: Flag, value: string) {
  model.value[flag] = value === 'unknown' ? null : value === 'yes'
}
</script>

<template>
  <section class="imprint-details v-stack">
    <h3 class="section-title">{{ t('legal.imprint_details_title') }}</h3>
    <p class="form-hint">{{ t('legal.imprint_details_hint') }}</p>
    <MadlinkSelectField
      :content-layer="202"
      :model-value="model.operator_type ?? 'unknown'"
      :options="operatorOptions"
      :label="t('legal.imprint_fields.operator_type')"
      :placeholder="t('legal.operator_options.unknown')"
      @update:model-value="setOperator"
    />
    <Transition name="collapse">
      <div
        v-if="model.operator_type === 'legal_entity'"
        class="form-grid"
      >
        <div
          v-for="field in entityFields"
          :key="field"
          class="form-group"
        >
          <label
            :for="`imprint-${field}`"
            class="madlink-dense-label"
            >{{ t(`legal.imprint_fields.${field}`) }}</label
          >
          <input
            :id="`imprint-${field}`"
            v-model="model[field]"
            class="form-input"
            maxlength="2000"
          />
        </div>
      </div>
    </Transition>
    <div
      v-for="group in groups"
      :key="group.flag"
      class="v-stack"
    >
      <MadlinkSelectField
        :content-layer="202"
        :model-value="model[group.flag] == null ? 'unknown' : model[group.flag] ? 'yes' : 'no'"
        :options="applicabilityOptions"
        :label="t(`legal.imprint_fields.${group.flag}`)"
        :placeholder="t('legal.applicability_options.unknown')"
        @update:model-value="setFlag(group.flag, $event)"
      />
      <Transition name="collapse">
        <div
          v-if="model[group.flag]"
          class="form-grid"
        >
          <div
            v-for="field in group.fields"
            :key="field"
            class="form-group"
          >
            <label
              :for="`imprint-${field}`"
              class="madlink-dense-label"
              >{{ t(`legal.imprint_fields.${field}`) }}</label
            >
            <input
              :id="`imprint-${field}`"
              v-model="model[field]"
              :type="field.endsWith('_url') ? 'url' : 'text'"
              class="form-input"
              maxlength="2000"
            />
          </div>
        </div>
      </Transition>
    </div>
  </section>
</template>

<style scoped>
.imprint-details {
  min-width: 0;
}
</style>
