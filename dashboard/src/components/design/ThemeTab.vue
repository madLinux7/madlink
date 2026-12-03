<script setup lang="ts">
import { Monitor } from '@lucide/vue'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useSaveStore } from '@/stores/save'
import ThemeSelector from './ThemeSelector.vue'
import FontConfig from './FontConfig.vue'
import AvatarConfig from './AvatarConfig.vue'
import BackgroundSelector from './BackgroundSelector.vue'
import GradientPicker from './GradientPicker.vue'
import AccentColorConfig from './AccentColorConfig.vue'
import LinkButtonConfig from './LinkButtonConfig.vue'
import QrCodeConfig from './QrCodeConfig.vue'
import GlobalCssEditor from './GlobalCssEditor.vue'
import SuccessToast from '@/components/ui/SuccessToast.vue'
import PageHeading from '@/components/ui/PageHeading.vue'

import { usePageDraftStore } from '@/stores/pageDraft'
import PageMediaEditor from '@/components/media/PageMediaEditor.vue'
const draft = usePageDraftStore()
const canWrite = computed(() => draft.page?.permissions.design.write ?? false)
const canUseMedia = computed(() => draft.page?.permissions.media.read ?? false)
const { t } = useI18n()
const saveStore = useSaveStore()

const showSavedToast = ref(false)

watch(
  () => saveStore.isDirty,
  (dirty, previousDirty) => {
    if (dirty && previousDirty === false) {
      saveStore.onSaveSuccess = () => {
        showSavedToast.value = true
      }
    }
  },
)
</script>

<template>
  <div
    class="v-stack"
    v-auto-animate="{ duration: 300 }"
  >
    <PageHeading
      :icon="Monitor"
      :title="t('nav.design')"
      :description="t('page_heading.design_desc')"
    />

    <ThemeSelector :read-only="!canWrite" />
    <fieldset
      class="v-stack design-fields"
      v-auto-animate="{ duration: 300 }"
      :disabled="!canWrite"
      :inert="!canWrite"
    >
      <GradientPicker />
      <BackgroundSelector />
      <FontConfig />
      <AvatarConfig />
      <AccentColorConfig />
      <LinkButtonConfig />
      <QrCodeConfig />
      <GlobalCssEditor />
    </fieldset>
    <Transition name="collapse">
      <PageMediaEditor
        v-if="!canWrite && canUseMedia"
        section="theme"
      />
    </Transition>

    <SuccessToast
      v-model:open="showSavedToast"
      :msg="t('theme.theme_saved')"
    />
  </div>
</template>

<style scoped>
.design-fields {
  min-width: 0;
  border: 0;
  padding: 0;
  margin: 0;
}
</style>
