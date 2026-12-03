<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import MadlinkSwitch from '@/components/ui/MadlinkSwitch.vue'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { Type } from '@lucide/vue'
import { useThemeFontConfig } from '@/composables/useThemeFontConfig'
import ThemeFontSelect from './ThemeFontSelect.vue'
import MadlinkSlider from '@/components/ui/MadlinkSlider.vue'

const { t } = useI18n()
const {
  head,
  body,
  headWeight,
  bodyWeight,
  headWeightDisabled,
  bodyWeightDisabled,
  useCustomFonts,
  headLabel,
  bodyLabel,
  fontGroups,
} = useThemeFontConfig()

const isCustomFonts = computed(() => useCustomFonts.value)
</script>

<template>
  <BorderHeadingCard
    group-action
    :icon="Type"
    :title="t('theme.fonts')"
    :description="t('theme.fonts_desc')"
  >
    <template #action>
      <label
        for="font-defaults-switch"
        class="switch-label"
      >
        {{ useCustomFonts ? t('theme.config_custom') : t('theme.config_standard') }}
      </label>
      <MadlinkSwitch
        id="font-defaults-switch"
        v-model="useCustomFonts"
      />
    </template>

    <Transition name="collapse">
      <div
        v-if="isCustomFonts"
        class="font-controls"
      >
        <ThemeFontSelect
          id="head-font-select"
          :label="t('theme.font_head')"
          :placeholder="headLabel"
          v-model="head"
          :groups="fontGroups"
        />

        <div class="font-weight-field">
          <span
            id="head-font-weight-label"
            class="madlink-dense-label"
            >{{ t('theme.font_weight') }}</span
          >
          <MadlinkSlider
            id="head-font-weight"
            v-model="headWeight"
            :disabled="headWeightDisabled"
            labelledby="head-font-weight-label"
            :min="100"
            :max="900"
            :step="100"
          />
        </div>

        <ThemeFontSelect
          id="body-font-select"
          :label="t('theme.font_body')"
          :placeholder="bodyLabel"
          v-model="body"
          :groups="fontGroups"
        />

        <div class="font-weight-field">
          <span
            id="body-font-weight-label"
            class="madlink-dense-label"
            >{{ t('theme.font_weight') }}</span
          >
          <MadlinkSlider
            id="body-font-weight"
            v-model="bodyWeight"
            :disabled="bodyWeightDisabled"
            labelledby="body-font-weight-label"
            :min="100"
            :max="900"
            :step="100"
          />
        </div>
      </div>
    </Transition>
  </BorderHeadingCard>
</template>

<style scoped>
.font-controls {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
  margin-top: 14px;
}

.font-weight-field {
  display: flex;
  flex-direction: column;
}

@media (max-width: 560px) {
  .font-controls {
    grid-template-columns: 1fr;
  }
}
</style>
