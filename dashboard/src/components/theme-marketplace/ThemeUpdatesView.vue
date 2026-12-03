<script setup lang="ts">
import { onMounted, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ThemeUpdateCandidate } from '@/api/themeMarketplace'
import { useThemeUpdates } from '@/composables/useThemeUpdates'
import { useThemeStore } from '@/stores/theme'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import SuccessToast from '@/components/ui/SuccessToast.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'

const { t, locale } = useI18n()
const themeStore = useThemeStore()
const {
  data,
  busy,
  loading,
  loadFailed,
  eligible,
  successOpen,
  errorOpen,
  message,
  codeText,
  load,
  act,
} = useThemeUpdates()
const confirmation = shallowRef<ThemeUpdateCandidate | null>(null)
onMounted(load)
function themeName(slug: string): string {
  return themeStore.themes.find((theme) => theme.slug === slug)?.name ?? t('themeUpdates.unknownTheme')
}
function date(value: string | null): string {
  return value ? new Date(value).toLocaleString(locale.value) : t('themeUpdates.never')
}
function update(item: ThemeUpdateCandidate): void {
  if (
    item.locally_modified ||
    item.reason === 'local_changes' ||
    item.reason === 'integrity_unknown'
  )
    confirmation.value = { ...item }
  else void act('single', item)
}
async function confirm(): Promise<void> {
  if (!confirmation.value) return
  await act('single', confirmation.value, true)
  confirmation.value = null
}
</script>

<template>
  <section
    class="theme-updates"
    :aria-label="t('themeUpdates.title')"
    :aria-busy="busy || loading"
  >
    <Transition
      name="collapse"
      mode="out-in"
    >
      <p
        v-if="loading"
        role="status"
      >
        {{ t('common.loading') }}
      </p>
      <div
        v-else-if="loadFailed"
        class="updates-empty"
      >
        <p>{{ t('themeUpdates.failed') }}</p>
        <button
          class="btn btn-secondary"
          type="button"
          @click="load"
        >
          {{ t('marketplace.retry') }}
        </button>
      </div>
      <div
        v-else-if="data"
        class="updates-content"
      >
        <div class="updates-summary">
          <div>
            <p>
              {{ t('themeUpdates.mode') }}: <strong>{{ t(`themeUpdates.${data.mode}`) }}</strong>
            </p>
            <p>{{ t('themeUpdates.lastAttempt') }}: {{ date(data.state.last_attempt_at) }}</p>
            <p>{{ t('themeUpdates.lastSuccess') }}: {{ date(data.state.last_success_at) }}</p>
            <p v-if="data.mode === 'auto'">{{ t('themeUpdates.autoHint') }}</p>
          </div>
          <div class="updates-actions">
            <button
              class="btn btn-secondary"
              type="button"
              :disabled="busy"
              @click="act('search')"
            >
              {{ t('themeUpdates.search') }}
            </button>
            <button
              class="btn btn-primary"
              type="button"
              :disabled="busy || !eligible.length"
              @click="act('batch')"
            >
              {{ t('themeUpdates.applyAll') }}
            </button>
          </div>
        </div>
        <p
          v-if="!data.candidates.length"
          class="updates-empty"
        >
          {{ t('themeUpdates.empty') }}
        </p>
        <ul
          v-else
          class="updates-list"
        >
          <li
            v-for="item in data.candidates"
            :key="item.slug"
            class="update-row"
          >
            <div class="update-description">
              <strong>{{ themeName(item.slug) }}</strong>
              <p>
                {{
                  t('themeUpdates.versions', {
                    installed: item.installed_version,
                    target: item.target_version,
                  })
                }}
              </p>
              <p v-if="item.reason">{{ codeText(item.reason) }}</p>
            </div>
            <button
              class="btn btn-secondary"
              type="button"
              :disabled="
                busy ||
                (!item.can_apply &&
                  !['local_changes', 'integrity_unknown'].includes(item.reason ?? ''))
              "
              @click="update(item)"
            >
              {{
                t(
                  item.locally_modified ||
                    item.reason === 'local_changes' ||
                    item.reason === 'integrity_unknown'
                    ? 'themeUpdates.overwrite'
                    : 'themeUpdates.apply',
                )
              }}
            </button>
          </li>
        </ul>
        <section
          v-if="data.state.results.length"
          class="updates-results"
          :aria-label="t('themeUpdates.results')"
        >
          <h3>{{ t('themeUpdates.results') }}</h3>
          <ul class="updates-list">
            <li
              v-for="result in data.state.results"
              :key="result.slug"
            >
              <strong>{{ themeName(result.slug) }}</strong
              >:
              {{ t(`themeUpdates.${result.status === 'failed' ? 'failedResult' : result.status}`)
              }}<span v-if="result.code"> — {{ codeText(result.code) }}</span>
            </li>
          </ul>
        </section>
      </div>
    </Transition>
    <ConfirmDialog
      :open="confirmation !== null"
      :layer="204"
      :title="t('themeUpdates.overwrite')"
      :description="
        confirmation
          ? t('themeUpdates.overwriteDescription', {
              name: themeName(confirmation.slug),
              version: confirmation.target_version,
            })
          : undefined
      "
      :confirm-text="t('themeUpdates.overwrite')"
      :loading="busy"
      danger
      @update:open="
        (value) => {
          if (!value) confirmation = null
        }
      "
      @confirm="confirm"
    />
    <SuccessToast
      v-model:open="successOpen"
      :msg="message"
    />
    <ErrorToast
      v-model:open="errorOpen"
      :msg="message"
    />
  </section>
</template>

<style scoped>
.theme-updates {
  overflow-y: auto;
  min-height: 0;
}
.updates-content {
  display: grid;
  gap: 1.25rem;
}
.updates-summary,
.update-row {
  display: flex;
  gap: 1rem;
  justify-content: space-between;
  align-items: flex-start;
}
.updates-summary p,
.update-description p {
  margin: 0.35rem 0;
}
.updates-actions {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 0.75rem;
}
.updates-actions .btn {
  width: 100%;
  justify-content: center;
  white-space: normal;
}
.updates-list {
  list-style: none;
  padding: 0;
  margin: 0;
  display: grid;
  gap: 0.75rem;
}
.update-row {
  padding: 1rem;
  border: 1px solid var(--border);
  border-radius: 0.75rem;
}
.update-description {
  min-width: 0;
  overflow-wrap: anywhere;
}
.updates-empty {
  padding: 1rem 0;
}
.updates-results h3 {
  margin: 0 0 0.75rem;
}
@media (max-width: 639px) {
  .updates-summary,
  .update-row {
    flex-direction: column;
  }
  .updates-actions,
  .update-row .btn {
    width: 100%;
  }
}
</style>
