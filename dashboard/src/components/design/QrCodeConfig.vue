<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import MadlinkSwitch from '@/components/ui/MadlinkSwitch.vue'
import { PhQrCode } from '@phosphor-icons/vue'

import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { usePageDraftStore } from '@/stores/pageDraft'

const { t } = useI18n()
const pageStore = usePageDraftStore()

const qrCodeValue = computed(() => pageStore.page?.theme_config?.qr_code ?? 'toggle')

const lastActiveQr = ref<'toggle' | 'always'>('toggle')

watch(
  qrCodeValue,
  (newVal) => {
    if (newVal && newVal !== 'hide') {
      lastActiveQr.value = newVal as 'toggle' | 'always'
    }
  },
  { immediate: true },
)

const qrActive = computed({
  get: () => qrCodeValue.value !== 'hide',
  set: (val) => {
    const config = { ...(pageStore.page?.theme_config ?? {}) }
    if (val) {
      config.qr_code = lastActiveQr.value
    } else {
      config.qr_code = 'hide'
    }
    pageStore.patchPage({ theme_config: config }, 'immediate')
  },
})

function updateConfig(value: 'toggle' | 'always') {
  const config = { ...(pageStore.page?.theme_config ?? {}), qr_code: value }
  pageStore.patchPage({ theme_config: config }, 'immediate')
}
</script>

<template>
  <BorderHeadingCard
    :icon="PhQrCode"
    :title="t('theme.qr_code_visibility')"
    :description="t('theme.qr_code_desc')"
    group-action
  >
    <template #action>
      <label
        for="qr-switch"
        class="switch-label"
      >
        {{ qrActive ? t('theme.color_global_activated') : t('theme.color_global_deactivated') }}
      </label>
      <MadlinkSwitch
        id="qr-switch"
        v-model="qrActive"
      />
    </template>

    <div
      class="config-field"
      :class="{ 'section-muted': !qrActive }"
    >
      <div class="toggle-group">
        <button
          class="toggle-btn"
          :class="{ 'toggle-btn--active': qrCodeValue === 'toggle' }"
          @click="updateConfig('toggle')"
        >
          {{ t('theme.qr_code_toggle') }}
        </button>
        <button
          class="toggle-btn"
          :class="{ 'toggle-btn--active': qrCodeValue === 'always' }"
          @click="updateConfig('always')"
        >
          {{ t('theme.qr_code_always') }}
        </button>
      </div>
    </div>
  </BorderHeadingCard>
</template>

<style scoped>
.toggle-group {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px;
}

.toggle-btn {
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 10px;
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  background: var(--muted);
  font-size: 14px;
  font-weight: 500;
  color: var(--muted-foreground);
  cursor: pointer;
  transition:
    border-color var(--transition),
    color var(--transition);
}

.toggle-btn:hover {
  border-color: var(--ring);
  color: var(--foreground);
}

.toggle-btn--active {
  border-color: var(--primary);
  color: var(--foreground);
}
</style>
