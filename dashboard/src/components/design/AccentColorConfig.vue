<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import MadlinkSwitch from '@/components/ui/MadlinkSwitch.vue'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { Circle } from '@lucide/vue'
import { usePageDraftStore } from '@/stores/pageDraft'
import ButtonColorPicker from '@/components/links/ButtonColorPicker.vue'

const { t } = useI18n()
const pageStore = usePageDraftStore()

const accentActive = computed({
  get: () => pageStore.page?.theme_config?.accent_color_active ?? false,
  set: (val) => {
    const current = pageStore.page?.theme_config ?? {}
    // An active accent needs a color; start a never-chosen accent on the white swatch.
    const config = {
      ...current,
      accent_color_active: val,
      ...(val && !current.accent_color ? { accent_color: '#FFFFFF' } : {}),
    }
    pageStore.patchPage({ theme_config: config }, 'immediate')
  },
})

const accentColor = computed(() => pageStore.page?.theme_config?.accent_color ?? null)

function updateAccentColor(value: string | null) {
  const config = { ...(pageStore.page?.theme_config ?? {}), accent_color: value }
  pageStore.patchPage({ theme_config: config }, 'immediate')
}
</script>

<template>
  <BorderHeadingCard
    group-action
    :icon="Circle"
    :title="t('theme.accent_color')"
    :description="t('theme.accent_color_desc')"
  >
    <template #action>
      <label
        for="accent-color-switch"
        class="switch-label"
      >
        {{ accentActive ? t('theme.accent_color_on') : t('theme.accent_color_off') }}
      </label>
      <MadlinkSwitch
        v-model="accentActive"
        id="accent-color-switch"
      />
    </template>
    <Transition name="collapse">
      <div
        v-if="accentActive"
        style="margin-top: 12px"
      >
        <ButtonColorPicker
          :model-value="accentColor"
          immediate
          @update:model-value="updateAccentColor($event)"
        />
      </div>
    </Transition>
  </BorderHeadingCard>
</template>
