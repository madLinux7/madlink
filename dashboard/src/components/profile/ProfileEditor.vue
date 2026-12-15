<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import { PhImage, PhMagnifyingGlass } from '@phosphor-icons/vue'
import { PhUser } from '@phosphor-icons/vue'
import { ref, watch, computed, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { usePageDraftStore } from '@/stores/pageDraft'
import { useAuthStore } from '@/stores/auth'
import MadlinkSwitch from '@/components/ui/MadlinkSwitch.vue'
import MediaPickerDialog from '@/components/media/MediaPickerDialog.vue'
import MediaDropTarget from '@/components/media/MediaDropTarget.vue'
import type { StagedMedia } from '@/api/media'
import ProfileImageUpload from './ProfileImageUpload.vue'
import SocialLinksEditor from './SocialLinksEditor.vue'
import SuccessToast from '@/components/ui/SuccessToast.vue'
import SetupDialog from './SetupDialog.vue'

import type { Page } from '@/types'
import PageHeading from '@/components/ui/PageHeading.vue'

const { t } = useI18n()
const draftStore = usePageDraftStore()
const auth = useAuthStore()
const linkImportAvailable = computed(() => auth.user?.link_import_available ?? false)
const route = useRoute()

const isFresh = computed(() => route.query.fresh !== undefined)

const form = ref<Partial<Page>>({})
const errors = computed<Record<string, string>>(() => {
  void draftStore.isValid
  return { ...draftStore.errors, title: draftStore.errors['profile.title'] ?? '' }
})
const saved = ref(false)
const setupOpen = ref(false)

function onSetupImported() {
  saved.value = true
}

let isInitializing = true

const ogPicker = useTemplateRef<InstanceType<typeof MediaPickerDialog>>('ogPicker')
const canWriteProfile = computed(() => draftStore.page?.permissions.profile.write ?? false)
const controlsLocked = computed(() => !canWriteProfile.value || draftStore.saving)
const seoCustom = computed(() => draftStore.seoEditor.custom)
const useProfileImage = computed(() => draftStore.seoEditor.useProfileImage)

function initForm() {
  const page = draftStore.page
  if (!page) return
  isInitializing = true
  form.value = {
    title: page.title,
    bio: page.bio ?? '',
    seo_title: page.seo_title ?? '',
    seo_description: page.seo_description ?? '',
  }
  // Wait a tick before enabling dirty tracking
  setTimeout(() => {
    isInitializing = false
  }, 50)
}

// Populate form when page loads
watch(
  () => draftStore.baseline,
  () => {
    initForm()
  },
  { immediate: true },
)

function checkDirty() {
  if (isInitializing) return
  draftStore.patchPage({
    title: form.value.title,
    bio: form.value.bio,
    seo_title: seoCustom.value ? form.value.seo_title || null : null,
    seo_description: seoCustom.value ? form.value.seo_description || null : null,
  })
}

watch(form, checkDirty, { deep: true })

const seoCustomModel = computed({
  get: () => seoCustom.value,
  set: (custom: boolean) => {
    draftStore.setSeoCustom(custom)
    form.value.seo_title = draftStore.page?.seo_title ?? ''
    form.value.seo_description = draftStore.page?.seo_description ?? ''
  },
})

const useProfileImageModel = computed({
  get: () => useProfileImage.value,
  set: (useProfile: boolean) => draftStore.setUseProfileImage(useProfile),
})

function onOgImageSelected(media: StagedMedia) {
  draftStore.selectOgImage({ url: media.url, key: media.key })
}
</script>

<template>
  <div class="v-stack">
    <PageHeading
      :icon="PhUser"
      :title="t('nav.profile')"
      :description="t('page_heading.profile_desc')"
    />

    <div
      v-if="linkImportAvailable && isFresh"
      class="setup-section setup-highlight hovering"
      style="margin-top: 4px"
    >
      <span>{{ t('setup_assistant.intro_text') }}</span>
      <button
        class="btn btn-secondary btn-small"
        @click="setupOpen = true"
      >
        {{ t('setup_assistant.btn_setup_now') }}
      </button>
    </div>

    <ProfileImageUpload />

    <BorderHeadingCard
      :icon="PhUser"
      :title="t('profile.details')"
      :description="t('profile.main_desc')"
    >
      <div class="form-fields">
        <div class="form-field">
          <label
            class="madlink-dense-label"
            for="title"
            >{{ t('profile.title') }}</label
          >
          <input
            id="title"
            v-model="form.title"
            type="text"
            :class="{ 'input-error': errors.title }"
          />
          <span
            v-if="errors.title"
            class="form-error"
            >{{ errors.title }}</span
          >
        </div>

        <div class="form-field">
          <label
            class="madlink-dense-label"
            for="bio"
            >{{ t('profile.bio') }}</label
          >
          <textarea
            id="bio"
            v-model="form.bio"
            rows="3"
          />
          <span
            v-if="errors.bio"
            class="form-error"
            >{{ errors.bio }}</span
          >
        </div>
      </div>
    </BorderHeadingCard>

    <BorderHeadingCard
      :icon="PhMagnifyingGlass"
      title="SEO"
      :description="t('profile.seo_desc')"
      group-action
    >
      <template #action>
        <label
          for="seo-sync-switch"
          class="switch-label"
        >
          {{ seoCustom ? t('profile.seo_custom') : t('profile.seo_sync') }}
        </label>
        <MadlinkSwitch
          id="seo-sync-switch"
          v-model="seoCustomModel"
          :disabled="controlsLocked"
        />
      </template>

      <div class="form-fields">
        <div class="form-field">
          <label
            class="madlink-dense-label"
            for="seo_title"
            >{{ t('profile.seo_title') }}</label
          >
          <input
            v-if="seoCustom"
            id="seo_title"
            v-model="form.seo_title"
            type="text"
          />
          <input
            v-else
            id="seo_title"
            :value="form.title"
            type="text"
            disabled
          />
        </div>

        <div class="form-field">
          <label
            class="madlink-dense-label"
            for="seo_desc"
            >{{ t('profile.seo_description') }}</label
          >
          <textarea
            v-if="seoCustom"
            id="seo_desc"
            v-model="form.seo_description"
            rows="2"
          />
          <textarea
            v-else
            id="seo_desc"
            :value="form.bio ?? ''"
            rows="2"
            disabled
          />
        </div>

        <Transition name="collapse">
          <div
            v-if="seoCustom"
            class="og-image-settings"
          >
            <div class="og-image-toggle">
              <label
                for="og-profile-image-switch"
                class="madlink-dense-label"
                >{{ t('profile.og_use_profile_image') }}</label
              >
              <MadlinkSwitch
                id="og-profile-image-switch"
                v-model="useProfileImageModel"
                :disabled="controlsLocked"
              />
            </div>

            <Transition name="collapse">
              <div
                v-if="!useProfileImage"
                class="og-image"
              >
                <MediaDropTarget
                  kind="og-image"
                  :picker="ogPicker"
                >
                  <div class="og-image__preview">
                    <img
                      v-if="draftStore.page?.og_image_url"
                      :src="draftStore.page.og_image_url"
                      class="og-image__img"
                      :alt="t('media.kind.og-image')"
                    />
                    <PhImage
                      v-else
                      :size="28"
                      aria-hidden="true"
                    />
                  </div>
                </MediaDropTarget>
                <div class="og-image__body">
                  <div class="og-image__actions">
                    <MediaPickerDialog
                      ref="ogPicker"
                      kind="og-image"
                      v-if="canWriteProfile"
                      @selected="onOgImageSelected"
                    />
                    <button
                      v-if="draftStore.page?.og_image_url"
                      type="button"
                      class="btn btn-ghost"
                      :disabled="draftStore.uploadCount > 0 || controlsLocked"
                      @click="draftStore.removeOgImage()"
                    >
                      {{ t('profile.og_remove_image') }}
                    </button>
                  </div>
                  <span class="og-image__hint">{{ t('profile.og_image_hint') }}</span>
                </div>
              </div>
            </Transition>
          </div>
        </Transition>
      </div>
    </BorderHeadingCard>

    <SocialLinksEditor :errors="errors" />

    <div
      v-if="linkImportAvailable && !isFresh"
      class="setup-section"
    >
      <span>{{ t('setup_assistant.intro_text') }}</span>
      <button
        class="btn btn-secondary btn-small"
        @click="setupOpen = true"
      >
        {{ t('setup_assistant.btn_setup_now') }}
      </button>
    </div>

    <SetupDialog
      v-if="linkImportAvailable"
      v-model:open="setupOpen"
      @imported="onSetupImported"
    />

    <SuccessToast
      v-model:open="saved"
      :msg="t('common.profile_saved')"
    />
  </div>
</template>

<style scoped>
.form-fields {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.fade-enter-active {
  animation: fade-in-slide 300ms ease-in;
}

.fade-leave-active {
  animation: fade-out-slide 300ms ease-out forwards;
}

@keyframes fade-in-slide {
  from {
    opacity: 0;
    transform: translateX(8px);
  }
  to {
    opacity: 1;
    transform: translateX(0);
  }
}

@keyframes fade-out-slide {
  from {
    opacity: 1;
    transform: translateX(0);
  }
  to {
    opacity: 0;
    transform: translateX(8px);
  }
}

.input-error {
  border-color: var(--destructive) !important;
  box-shadow: 0 0 0 3px color-mix(in oklch, var(--destructive) 14%, transparent) !important;
}

#bio,
#seo_desc {
  resize: vertical;
}

input:disabled,
textarea:disabled {
  opacity: 0.7;
  cursor: not-allowed;
}

.og-image-settings {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.og-image-toggle {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.og-image-toggle .madlink-dense-label {
  margin: 0;
  cursor: pointer;
}

.og-image {
  display: flex;
  align-items: center;
  gap: 16px;
}

.og-image__preview {
  width: 120px;
  aspect-ratio: 1200 / 630;
  border-radius: var(--radius-sm);
  overflow: hidden;
  background: var(--secondary);
  border: 1px solid var(--border);
  flex-shrink: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  color: var(--muted-foreground);
}

.og-image__img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.og-image__body {
  display: flex;
  flex-direction: column;
  gap: 6px;
  min-width: 0;
}

.og-image__actions {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
}

.og-image__hint {
  font-size: 12px;
  color: var(--muted-foreground);
}

.setup-section {
  padding: 16px;
  background-color: var(--muted);
  border: 1px solid var(--border);
  border-radius: 8px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
}
.setup-section span {
  font-size: 14px;
  color: var(--muted-foreground);
}
.btn-small {
  padding: 6px 12px;
  font-size: 14px;
}
</style>
