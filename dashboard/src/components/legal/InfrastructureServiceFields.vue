<script setup lang="ts">
import { computed, reactive } from 'vue'
import { useI18n } from 'vue-i18n'
import MadlinkSelectField from '@/components/ui/MadlinkSelectField.vue'
import type { InfrastructureService } from '@/api/legalInfrastructure'
const model = defineModel<InfrastructureService>({ required: true })
defineProps<{ prefix: string }>()
const { t } = useI18n()
const textFields = [
  'provider',
  'address',
  'purpose',
  'recipient_role',
  'retention',
  'target_country',
  'transfer_mechanism',
  'evidence_notes',
] as const
const arrayFields = ['countries', 'data_categories'] as const
const transferOptions = computed(() =>
  ['unknown', 'yes', 'no'].map((value) => ({ value, label: t(`infrastructure.${value}`) })),
)
// The typed text is kept as-is; re-rendering the parsed list would eat a trailing comma.
const listText = reactive({
  countries: model.value.countries?.join(', ') ?? '',
  data_categories: model.value.data_categories?.join(', ') ?? '',
})
function updateList(field: (typeof arrayFields)[number], event: Event) {
  const value = (event.target as HTMLInputElement).value
  listText[field] = value
  model.value[field] = value
    .split(',')
    .map((item) => item.trim())
    .filter(Boolean)
}
</script>
<template>
  <div class="service-grid">
    <div
      v-for="field in textFields"
      :key="field"
      class="form-group"
    >
      <label
        class="madlink-dense-label"
        :for="`${prefix}-${field}`"
        >{{ t(`infrastructure.fields.${field}`) }}</label
      >
      <textarea
        :id="`${prefix}-${field}`"
        v-model="model[field]"
        class="form-input"
        rows="2"
        maxlength="5000"
      />
    </div>
    <div
      v-for="field in arrayFields"
      :key="field"
      class="form-group"
    >
      <label
        class="madlink-dense-label"
        :for="`${prefix}-${field}`"
        >{{ t(`infrastructure.fields.${field}`) }}</label
      >
      <input
        :id="`${prefix}-${field}`"
        class="form-input"
        :value="listText[field]"
        @input="updateList(field, $event)"
      />
      <span class="section-desc">{{ t('infrastructure.comma_separated') }}</span>
    </div>
    <MadlinkSelectField
      :id="`${prefix}-transfer`"
      :model-value="model.third_country_status ?? 'unknown'"
      :label="t('infrastructure.fields.third_country_status')"
      :placeholder="t('infrastructure.unknown')"
      :options="transferOptions"
      @update:model-value="
        model.third_country_status = $event as InfrastructureService['third_country_status']
      "
    />
  </div>
</template>
<style scoped>
.service-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 16px;
}
.form-group {
  min-width: 0;
}
.form-input {
  width: 100%;
  box-sizing: border-box;
}
@media (max-width: 600px) {
  .service-grid {
    grid-template-columns: 1fr;
  }
}
</style>
