<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import { computed, ref, watch } from 'vue'
import { deleteAccount } from '@/api/accounts'
import { deletionPreview, type DeletionPreview } from '@/api/ownership'
import { useI18n } from 'vue-i18n'
import type { AccountRecord } from '@/api/accounts'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
import { useActionFeedback } from '@/composables/useActionFeedback'
const props = defineProps<{ account: AccountRecord }>()
const emit = defineEmits<{ deleted: [] }>()
const { t } = useI18n()
const preview = ref<DeletionPreview | null>(null)
const confirmOpen = ref(false)
const loading = ref(false)
const feedback = useActionFeedback()
const { busy, errorMessage, errorToastOpen } = feedback
const blockers = computed(() =>
  Object.entries(preview.value?.blockers ?? {}).filter(([, items]) => items.length > 0),
)
let sequence = 0
async function refresh() {
  const current = ++sequence
  const id = props.account.id
  loading.value = true
  preview.value = null
  try {
    const result = await deletionPreview(id)
    if (sequence === current) preview.value = result
  } finally {
    if (sequence === current) loading.value = false
  }
}
watch(
  () => props.account.id,
  () => {
    confirmOpen.value = false
    void feedback.run(refresh, '')
  },
  { immediate: true },
)
async function confirm() {
  confirmOpen.value = false
  if (await feedback.run(() => deleteAccount(props.account.id), '')) emit('deleted')
  else await refresh().catch(() => undefined)
}
</script>
<template>
  <BorderHeadingCard
    as="section"
    :title="t('accounts.delete_account')"
    class="account-card deletion-card"
  >
    <p class="section-desc">{{ t('ownership.delete_description') }}</p>
    <Transition name="collapse">
      <button
        v-if="!preview?.allowed"
        class="btn btn-secondary"
        :disabled="busy || loading"
        @click="feedback.run(refresh, '')"
      >
        {{ t('ownership.refresh_blockers') }}
      </button>
    </Transition>
    <Transition name="collapse">
      <div
        v-if="preview"
        class="v-stack lifecycle-section"
      >
        <p v-if="!preview.allowed">{{ t('ownership.delete_blocked') }}</p>
        <div
          v-for="[key, items] in blockers"
          :key="key"
        >
          <h4>{{ t(`ownership.blockers.${key}`) }} ({{ items.length }})</h4>
          <ol class="numbered-list">
            <li
              v-for="item in items"
              :key="item.id"
            >
              {{
                item.title ||
                item.slug ||
                item.display_name ||
                item.name ||
                item.email ||
                item.original_name ||
                item.kind ||
                item.id
              }}
            </li>
          </ol>
        </div>
        <button
          class="btn btn-danger"
          :disabled="busy || !preview.allowed"
          @click="confirmOpen = true"
        >
          {{ t('accounts.delete_account') }}
        </button>
      </div>
    </Transition>
    <ConfirmDialog
      :open="confirmOpen"
      :title="t('accounts.delete_account')"
      :description="t('ownership.confirm_delete')"
      danger
      :loading="busy"
      @update:open="confirmOpen = $event"
      @confirm="confirm"
    />
    <ErrorToast
      v-model:open="errorToastOpen"
      :msg="errorMessage"
    />
  </BorderHeadingCard>
</template>
<style scoped>
.deletion-card {
  display: grid;
  gap: 12px;
  min-width: 0;
}
.lifecycle-section {
  gap: 12px;
  min-width: 0;
}
.btn {
  width: fit-content;
  max-width: 100%;
}
.lifecycle-section h4 + ol {
  margin-block-start: 4px;
}
</style>
