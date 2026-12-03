<script setup lang="ts">
import { computed, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import MadlinkSelectField from './MadlinkSelectField.vue'
import { storageUnits, storageUnitBytes, type StorageUnit } from '@/utils/bytesToHumanReadable'

const props = withDefaults(defineProps<{ id: string; disabled?: boolean; min?: number }>(), {
  min: 0,
})
const bytes = defineModel<number>({ required: true })
const { t } = useI18n()
const unit = shallowRef<StorageUnit>('MB')
const unitOptions = storageUnits.map((value) => ({ value, label: value }))
const value = computed<number | string>({
  get: () => (Number.isFinite(bytes.value) ? bytes.value / storageUnitBytes[unit.value] : ''),
  set: (value) => {
    bytes.value = value === '' ? NaN : Math.round(Number(value) * storageUnitBytes[unit.value])
  },
})
</script>

<template>
  <div class="storage-value-row">
    <input
      :id="props.id"
      v-model.number="value"
      type="number"
      :min="props.min / storageUnitBytes[unit]"
      :max="Number.MAX_SAFE_INTEGER / storageUnitBytes[unit]"
      step="any"
      required
      :disabled="props.disabled"
    />
    <MadlinkSelectField
      :id="`${props.id}-unit`"
      v-model="unit"
      :aria-label="t('quota.storage_unit')"
      :placeholder="t('quota.storage_unit')"
      :options="unitOptions"
      :disabled="props.disabled"
    />
  </div>
</template>

<style scoped>
.storage-value-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 96px;
  gap: 8px;
  align-items: center;
  min-width: 0;
}
.storage-value-row > input {
  width: 100%;
  min-width: 0;
}
</style>
