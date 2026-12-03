<script setup lang="ts">
import { watch } from 'vue'
import {
  useSecurityEnrollment,
  type SecurityEnrollmentApi,
} from '@/composables/useSecurityEnrollment'
import TotpEnrollment from './TotpEnrollment.vue'
import PasskeyEnrollment from './PasskeyEnrollment.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
import SuccessToast from '@/components/ui/SuccessToast.vue'
const props = defineProps<{
  api?: SecurityEnrollmentApi
  restricted?: boolean
  borderHeading?: boolean
}>()
const emit = defineEmits<{ busy: [value: boolean] }>()
const state = useSecurityEnrollment(props.api, props.restricted)
watch(state.feedback.busy, (value) => emit('busy', value), { immediate: true })
const { successMessage, errorMessage, successToastOpen, errorToastOpen } = state.feedback
</script>
<template>
  <div class="security-enrollment">
    <TotpEnrollment
      :state="state.totp"
      :border-heading="borderHeading"
    /><PasskeyEnrollment
      :state="state.passkeys"
      :border-heading="borderHeading"
    />
  </div>
  <SuccessToast
    v-model:open="successToastOpen"
    :msg="successMessage"
  /><ErrorToast
    v-model:open="errorToastOpen"
    :msg="errorMessage"
  />
</template>
<style scoped>
.security-enrollment {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
  min-width: 0;
}
@media (max-width: 760px) {
  .security-enrollment {
    grid-template-columns: 1fr;
  }
}
</style>
