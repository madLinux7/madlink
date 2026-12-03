<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import {
  getInfrastructure,
  saveInfrastructure,
  emptyInfrastructureConfig,
  emptyInfrastructureService,
  infrastructureCategories,
  type InfrastructureState,
  type InfrastructureCategory,
  type InfrastructureStatus,
  type InfrastructureService,
} from '@/api/legalInfrastructure'
import InfrastructureServiceFields from './InfrastructureServiceFields.vue'
import MadlinkSelectField from '@/components/ui/MadlinkSelectField.vue'
import SuccessToast from '@/components/ui/SuccessToast.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
const { t } = useI18n()
const auth = useAuthStore()
const state = ref<InfrastructureState | null>(null)
const draft = ref(emptyInfrastructureConfig())
const loading = ref(true)
const failed = ref(false)
const saving = ref(false)
const successOpen = ref(false)
const errorOpen = ref(false)
const errorMessage = ref('')
const capabilities = computed(() => {
  const user = auth.user?.global_infrastructure_capabilities
  const current = state.value?.capabilities
  return { edit: Boolean(user?.edit && current?.edit) }
})
const canSave = computed(() => state.value?.enabled && capabilities.value.edit)
const statuses = computed(() =>
  ['not_used', 'configured'].map((value) => ({
    value,
    label: t(`infrastructure.${value}`),
  })),
)
let nextServiceKey = 0
const serviceKeys = new WeakMap<InfrastructureService, number>()
function serviceKey(service: InfrastructureService): number {
  let key = serviceKeys.get(service)
  if (key === undefined) {
    key = nextServiceKey++
    serviceKeys.set(service, key)
  }
  return key
}
function measureService(element: Element) {
  if (element instanceof HTMLElement) {
    element.style.setProperty('--service-height', `${element.scrollHeight}px`)
  }
}
function leaveService(element: Element) {
  measureService(element)
  if (element instanceof HTMLElement) {
    element.inert = true
  }
}
function removeService(category: InfrastructureCategory, service: InfrastructureService) {
  const services = draft.value[category].services
  const index = services.indexOf(service)
  if (index === -1 || services.length <= 1) return
  services.splice(index, 1)
}
function accept(next: InfrastructureState) {
  state.value = next
  draft.value = structuredClone(next.categories)
}
async function load() {
  loading.value = true
  failed.value = false
  try {
    accept(await getInfrastructure())
  } catch {
    failed.value = true
  } finally {
    loading.value = false
  }
}
function setStatus(category: InfrastructureCategory, value: string) {
  const entry = draft.value[category]
  entry.status = value as InfrastructureStatus
  if (value === 'configured' && !entry.services.length)
    entry.services.push(emptyInfrastructureService())
}
async function save() {
  if (!state.value || !canSave.value) return
  saving.value = true
  try {
    accept(await saveInfrastructure(state.value, draft.value))
    successOpen.value = true
  } catch {
    errorMessage.value = t('infrastructure.save_failed')
    errorOpen.value = true
  } finally {
    saving.value = false
  }
}
onMounted(load)
</script>
<template>
  <div class="v-stack">
    <p
      v-if="loading"
      role="status"
    >
      {{ t('common.loading') }}
    </p>
    <div
      v-else-if="failed"
      class="card v-stack"
      role="alert"
    >
      <p>{{ t('infrastructure.load_failed') }}</p>
      <button
        class="btn btn-secondary"
        @click="load"
      >
        {{ t('infrastructure.reload') }}
      </button>
    </div>
    <form
      v-else-if="state?.enabled"
      class="v-stack"
      @submit.prevent="save"
    >
      <div class="card v-stack">
        <p>{{ t('infrastructure.active') }}</p>
        <button
          type="button"
          class="btn btn-secondary"
          :disabled="saving"
          @click="load"
        >
          {{ t('infrastructure.reload') }}
        </button>
      </div>
      <fieldset
        :disabled="!canSave || saving"
        class="infrastructure-fields v-stack"
      >
        <BorderHeadingCard
          as="section"
          :title="t(`infrastructure.categories.${category}`)"
          v-for="category in infrastructureCategories"
          :key="category"
          class="v-stack"
        >
          <MadlinkSelectField
            :id="`infrastructure-${category}`"
            :model-value="draft[category].status"
            :label="t('infrastructure.status')"
            :placeholder="t('infrastructure.not_used')"
            :options="statuses"
            :disabled="!canSave || saving"
            @update:model-value="setStatus(category, $event)"
          />
          <Transition name="collapse">
            <div
              v-if="draft[category].status === 'configured'"
              class="service-list v-stack"
            >
              <TransitionGroup
                name="collapse"
                tag="div"
                class="service-cards v-stack"
                @enter="measureService"
                @before-leave="leaveService"
              >
                <div
                  v-for="(service, index) in draft[category].services"
                  :key="serviceKey(service)"
                  class="service-transition"
                >
                  <section
                    class="service-card v-stack"
                    :aria-labelledby="`${category}-${serviceKey(service)}-heading`"
                  >
                    <div class="service-card-header">
                      <h3
                        :id="`${category}-${serviceKey(service)}-heading`"
                        class="service-card-title"
                      >
                        {{ service.provider?.trim() || t('infrastructure.new_service') }}
                      </h3>
                      <button
                        type="button"
                        class="btn btn-danger"
                        :disabled="draft[category].services.length === 1"
                        @click="removeService(category, service)"
                      >
                        {{ t('infrastructure.remove_service') }}
                      </button>
                    </div>
                    <InfrastructureServiceFields
                      v-model="draft[category].services[index]!"
                      :prefix="`${category}-${serviceKey(service)}`"
                    />
                  </section>
                </div>
              </TransitionGroup>
              <button
                type="button"
                class="btn btn-secondary"
                :disabled="draft[category].services.length >= 50"
                @click="draft[category].services.push(emptyInfrastructureService())"
              >
                {{ t('infrastructure.add_service') }}
              </button>
            </div>
          </Transition>
        </BorderHeadingCard>
      </fieldset>
      <div class="actions">
        <button
          v-if="canSave"
          class="btn btn-primary"
          type="submit"
          :disabled="saving"
        >
          {{ t('infrastructure.save') }}
        </button>
      </div>
    </form>
    <div
      v-if="state && !state.enabled"
      class="card"
      role="status"
    >
      {{ t('infrastructure.inactive') }}
    </div>
    <SuccessToast
      v-model:open="successOpen"
      :msg="t('infrastructure.saved')"
    />
    <ErrorToast
      v-model:open="errorOpen"
      :msg="errorMessage"
    />
  </div>
</template>
<style scoped>
.infrastructure-fields {
  border: 0;
  padding: 0;
  margin: 0;
  min-width: 0;
}
.card {
  --card-padding: 16px;
  padding: var(--card-padding);
  min-width: 0;
}
.service-cards,
.service-list {
  gap: 24px;
}
.service-transition.collapse-enter-active,
.service-transition.collapse-leave-active {
  max-height: var(--service-height);
}
.service-transition.collapse-enter-from,
.service-transition.collapse-leave-to {
  max-height: 0;
}
.service-card {
  min-width: 0;
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  padding: 16px;
}
.service-card-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 8px 16px;
}
.service-card-title {
  flex: 1 1 160px;
  min-width: 0;
  margin: 0;
  font-size: 14px;
  font-weight: 600;
  overflow-wrap: anywhere;
}
.service-card-header .btn {
  flex: 0 0 auto;
  margin-left: auto;
}
.actions {
  display: flex;
  justify-content: flex-end;
  flex-wrap: wrap;
  gap: 12px;
}
.btn {
  min-height: 44px;
}
@media (max-width: 600px) {
  .card {
    --card-padding: 16px;
  }
}
</style>
