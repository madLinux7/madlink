<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { usePageDraftStore } from '@/stores/pageDraft'
import ProfileImageUpload from '@/components/profile/ProfileImageUpload.vue'
import BackgroundImageUpload from '@/components/design/BackgroundImageUpload.vue'
import ThumbnailUploader from '@/components/links/ThumbnailUploader.vue'
import type { Section } from '@/types'
import type { StagedMedia } from '@/api/media'
defineProps<{ section: Section }>()
const { t } = useI18n()
const draft = usePageDraftStore()
function thumbnail(id: string | undefined, media: StagedMedia | null) {
  draft.setLinks(
    draft.links.map((link) =>
      link.id === id
        ? { ...link, thumbnail_url: media?.url ?? null, thumbnail_asset_key: media?.key ?? null }
        : link,
    ),
  )
}
</script>
<template>
  <div class="v-stack">
    <h2>
      {{
        t(
          'media.kind.' +
            (section === 'profile'
              ? 'profile-image'
              : section === 'theme'
                ? 'background'
                : 'link-thumbnail'),
        )
      }}
    </h2>
    <p>
      {{ t(draft.page?.permissions.media.write ? 'media.fields_only' : 'media.fields_only_read') }}
    </p>
    <Transition
      name="collapse"
      mode="out-in"
    >
      <ProfileImageUpload v-if="section === 'profile'" />
      <BackgroundImageUpload v-else-if="section === 'theme'" />
      <div
        v-else
        class="v-stack"
      >
        <div
          v-for="link in draft.links"
          :key="link.id"
          class="card"
        >
          <h3>{{ link.title }}</h3>
          <ThumbnailUploader
            :thumbnail-url="link.thumbnail_url"
            @selected="thumbnail(link.id, $event)"
            @delete="thumbnail(link.id, null)"
          />
        </div>
      </div>
    </Transition>
  </div>
</template>
