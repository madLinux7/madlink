<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import LegalPageAssignmentBlock from './LegalPageAssignmentBlock.vue'
import SuccessToast from '@/components/ui/SuccessToast.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
import { assignInstanceLegal, getInstanceLegalUrls } from '@/api/instanceLegals'
import { useLegalStore } from '@/stores/legal'
import type { InstanceLegalType } from '@/types'

const props = defineProps<{ type: InstanceLegalType }>()

const { t } = useI18n()
const legalStore = useLegalStore()
const publicUrl = ref<string | null>(null)
const saving = ref(false)
const successOpen = ref(false)
const errorOpen = ref(false)

const assignedId = computed(
  () => legalStore.legalsByType[props.type].find((legal) => legal.instance_wide)?.id ?? null,
)

// Best effort: without the URL the block only hides its open link.
async function loadPublicUrl(): Promise<void> {
  publicUrl.value = await getInstanceLegalUrls()
    .then((urls) => urls[props.type])
    .catch(() => null)
}

async function assign(legalId: string | null): Promise<void> {
  if (saving.value || legalId === assignedId.value) return
  saving.value = true
  successOpen.value = false
  errorOpen.value = false
  try {
    legalStore.applyInstanceAssignment(await assignInstanceLegal(props.type, legalId))
  } catch {
    errorOpen.value = true
    return
  } finally {
    saving.value = false
  }
  successOpen.value = true
  await loadPublicUrl()
}

onMounted(loadPublicUrl)
</script>

<template>
  <LegalPageAssignmentBlock
    :type="type"
    :title="t('legal.instance_wide_title')"
    :model-value="assignedId"
    :open-url="assignedId ? publicUrl : null"
    :empty-text="t('legal.instance_no_assignment')"
    context-key="instance"
    @update:model-value="assign"
  />
  <SuccessToast
    v-model:open="successOpen"
    :msg="t('legal.instance_assigned')"
  />
  <ErrorToast
    v-model:open="errorOpen"
    :msg="t('legal.instance_assign_failed')"
  />
</template>
