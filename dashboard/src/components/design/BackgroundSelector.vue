<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import { PhPanorama } from '@phosphor-icons/vue'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { usePageDraftStore } from '@/stores/pageDraft'
import { RadioGroupRoot, RadioGroupItem, RadioGroupIndicator } from 'reka-ui'

import BackgroundImageUpload from './BackgroundImageUpload.vue'

const { t } = useI18n()
const pageStore = usePageDraftStore()

const background = computed({
  get: () => pageStore.page?.theme_config?.background ?? 'gradient',
  set: (val: string) => {
    const bgMode = val as 'gradient' | 'profile_pic' | 'custom'
    const config = { ...(pageStore.page?.theme_config ?? {}), background: bgMode }
    pageStore.patchPage({ theme_config: config }, 'immediate')
  },
})

const options = computed(() => [
  { value: 'gradient', label: t('theme.bg_gradient', 'Color Gradient'), disabled: false },
  {
    value: 'profile_pic',
    label: t('theme.bg_profile_pic', 'Profile Picture (Blurred)'),
    disabled: !pageStore.page?.image_url,
  },
  { value: 'custom', label: t('theme.bg_custom', 'Custom Upload'), disabled: false },
])
</script>

<template>
  <BorderHeadingCard
    :icon="PhPanorama"
    :title="t('theme.background', 'Background')"
    :description="t('theme.background_desc')"
  >
    <div class="input-group">
      <RadioGroupRoot
        v-model="background"
        class="radio-group"
        aria-label="Background mode"
      >
        <div
          v-for="option in options"
          :key="option.value"
          class="radio-item"
        >
          <RadioGroupItem
            :id="`bg-${option.value}`"
            :value="option.value"
            class="radio-button"
            :disabled="option.disabled"
          >
            <RadioGroupIndicator class="radio-indicator" />
          </RadioGroupItem>
          <label
            class="radio-label"
            :for="`bg-${option.value}`"
            :class="{ 'is-disabled': option.disabled }"
          >
            {{ option.label }}
          </label>
        </div>
      </RadioGroupRoot>
    </div>

    <Transition name="collapse">
      <BackgroundImageUpload v-if="background === 'custom'" />
    </Transition>
  </BorderHeadingCard>
</template>

<style scoped></style>
