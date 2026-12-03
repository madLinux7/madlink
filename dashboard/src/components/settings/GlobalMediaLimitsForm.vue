<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import { computed, ref, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import ByteInput from '@/components/ui/ByteInput.vue'
import SuccessToast from '@/components/ui/SuccessToast.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
import { apiErrorMessage } from '@/api/apiError'
import { saveGlobalSettings, type MediaLimits } from '@/api/globalSettings'

const props = defineProps<{ limits: MediaLimits | null; loading: boolean }>()
const { t } = useI18n()
const saved = ref<MediaLimits | null>(null)
const draft = ref<MediaLimits>({ max_image_dimension: 2560, max_media_size: 52428800 })
const busy = shallowRef(false)
const errorMessage = shallowRef('')
const successToastOpen = shallowRef(false)
const errorToastOpen = shallowRef(false)
watch(
  () => props.limits,
  (limits) => {
    if (limits && saved.value === null) {
      saved.value = { ...limits }
      draft.value = { ...limits }
    }
  },
  { immediate: true },
)
const dirty = computed(
  () =>
    saved.value &&
    (draft.value.max_image_dimension !== saved.value.max_image_dimension ||
      draft.value.max_media_size !== saved.value.max_media_size),
)
async function save() {
  if (busy.value) return
  busy.value = true
  successToastOpen.value = false
  errorToastOpen.value = false
  try {
    const result = await saveGlobalSettings({ limits: { ...draft.value } })
    saved.value = { ...result.limits }
    draft.value = { ...result.limits }
    successToastOpen.value = true
  } catch (error: unknown) {
    errorMessage.value = apiErrorMessage(error) ?? t('global_settings.limits_failed')
    errorToastOpen.value = true
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <BorderHeadingCard
    as="form"
    :title="t('global_settings.limits')"
    class="media-limits-form"
    @submit.prevent="save"
  >
    <div class="limits-table">
      <table>
        <thead>
          <tr>
            <th scope="col">{{ t('global_settings.setting') }}</th>
            <th scope="col">{{ t('global_settings.value') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr>
            <th scope="row">
              <label for="max-image-dimension">{{
                t('global_settings.max_image_dimension')
              }}</label>
            </th>
            <td>
              <div class="dimension-value">
                <input
                  id="max-image-dimension"
                  v-model.number="draft.max_image_dimension"
                  type="number"
                  min="200"
                  max="16383"
                  step="1"
                  required
                  :disabled="loading || busy"
                /><span>px</span>
              </div>
            </td>
          </tr>
          <tr>
            <th scope="row">
              <label for="max-media-size">{{ t('global_settings.max_media_size') }}</label>
            </th>
            <td>
              <ByteInput
                id="max-media-size"
                v-model="draft.max_media_size"
                :min="1"
                :disabled="loading || busy"
              />
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <button
      class="btn btn-primary"
      type="submit"
      :disabled="loading || busy || !dirty"
    >
      {{ t('common.save') }}
    </button>
  </BorderHeadingCard>
  <SuccessToast
    v-model:open="successToastOpen"
    :msg="t('global_settings.limits_saved')"
  />
  <ErrorToast
    v-model:open="errorToastOpen"
    :msg="errorMessage"
  />
</template>

<style scoped>
.media-limits-form {
  display: grid;
  gap: 16px;
  min-width: 0;
}
.media-limits-form > button {
  justify-self: end;
}
.section-desc {
  margin: 0;
}
.limits-table {
  overflow-x: auto;
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
}
.limits-table table {
  width: 100%;
  border-collapse: collapse;
}
.limits-table th,
.limits-table td {
  padding: 12px 14px;
  text-align: left;
  border-bottom: 1px solid var(--border);
}
.limits-table tbody th {
  font-size: 13px;
  font-weight: 450;
}
.limits-table thead th {
  font-size: 11px;
  text-transform: uppercase;
  color: var(--muted-foreground);
}
.limits-table td {
  width: 260px;
  min-width: 210px;
}
.limits-table tbody tr:last-child th,
.limits-table tbody tr:last-child td {
  border-bottom: 0;
}
.dimension-value {
  display: flex;
  align-items: center;
  gap: 8px;
}
.dimension-value input {
  min-width: 0;
  width: 100%;
}
</style>
