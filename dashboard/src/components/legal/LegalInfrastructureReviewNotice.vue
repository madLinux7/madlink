<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { PhCheckFat } from '@phosphor-icons/vue'
import type { Legal } from '@/types'
import { useLegalStore } from '@/stores/legal'
import SuccessToast from '@/components/ui/SuccessToast.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
import LegalNoticePopover from './LegalNoticePopover.vue'
import LegalCompletenessNotice from './LegalCompletenessNotice.vue'

const props = defineProps<{ legal: Legal | null | undefined; contentLayer?: number }>()
const { t, locale } = useI18n()
const store = useLegalStore()
const saving = ref(false)
const success = ref(false)
const failed = ref(false)
let reviewFocusTarget: HTMLElement | null = null
const current = computed(
  () => store.legals.find((item) => item.id === props.legal?.id) ?? props.legal,
)
const review = computed(() => current.value?.infrastructure_review)
const warnings = computed(() => current.value?.completeness?.warnings ?? [])
const changedAt = computed(() =>
  review.value?.changed_at
    ? new Date(review.value.changed_at).toLocaleDateString(locale.value)
    : '',
)
async function confirm(event: MouseEvent) {
  if (!current.value?.permissions.update || !review.value?.required || saving.value) return
  const button = event.currentTarget
  reviewFocusTarget =
    button instanceof HTMLElement && document.activeElement === button
      ? button.closest<HTMLElement>('.legal-notice-content')
      : null
  saving.value = true
  try {
    await store.confirmInfrastructureReview(current.value.id, review.value.revision)
    success.value = true
  } catch {
    reviewFocusTarget = null
    failed.value = true
  } finally {
    saving.value = false
  }
}

function focusRemainingNotice(): void {
  const content = reviewFocusTarget
  reviewFocusTarget = null
  if (
    warnings.value.length &&
    content?.isConnected &&
    content.dataset.state === 'open' &&
    document.activeElement === document.body
  ) {
    content.focus()
  }
}
</script>

<template>
  <LegalNoticePopover
    :visible="Boolean(review?.required || warnings.length)"
    :label="t('legal.notice')"
    :content-layer="contentLayer"
  >
    <Transition
      name="collapse"
      @after-leave="focusRemainingNotice"
    >
      <div
        v-if="review?.required"
        class="infrastructure-review v-stack"
      >
        <p>{{ t('legal.infrastructure_review', { date: changedAt }) }}</p>
        <button
          v-if="current?.permissions.update"
          type="button"
          class="btn btn-secondary"
          :disabled="saving"
          :aria-busy="saving"
          @click="confirm"
        >
          <PhCheckFat
            :size="16"
            aria-hidden="true"
          />
          {{ t('legal.infrastructure_review_confirm') }}
        </button>
      </div>
    </Transition>
    <LegalCompletenessNotice
      embedded
      :warnings="warnings"
    />
  </LegalNoticePopover>
  <SuccessToast
    v-model:open="success"
    :msg="t('legal.infrastructure_review_success')"
  />
  <ErrorToast
    v-model:open="failed"
    :msg="t('legal.infrastructure_review_failed')"
  />
</template>

<style scoped>
.infrastructure-review {
  margin-bottom: 12px;
}
.infrastructure-review p {
  margin: 0;
}
.infrastructure-review button {
  align-self: flex-start;
}
</style>
