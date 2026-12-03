<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import { PhArrowDown, PhArrowUp, PhX } from '@phosphor-icons/vue'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useDraftLinkRows } from '@/composables/useDraftLinkRows'
import { Radio } from '@lucide/vue'
import MadlinkSelectField from '@/components/ui/MadlinkSelectField.vue'

const props = defineProps<{
  errors: Record<string, string>
}>()

const { t } = useI18n()

const CATEGORIZED_PLATFORMS = {
  social_media: ['facebook', 'twitter', 'instagram', 'tiktok', 'snapchat', 'youtube', 'twitch'],
  music: ['spotify', 'tidal', 'deezer', 'applemusic', 'amazonmusic', 'pandora'],
  productive: ['linkedin', 'github', 'website', 'email'],
}

const { links, addLink, removeLink, moveLink } = useDraftLinkRows('social_links', 'email', {
  fromDraft: (link) => (link.platform === 'email' ? link.url.replace(/^mailto:/i, '') : link.url),
  toDraft: (link) =>
    link.platform === 'email' && !/^mailto:/i.test(link.url)
      ? `mailto:${link.url.trim()}`
      : link.url,
})
const platformGroups = computed(() =>
  Object.entries(CATEGORIZED_PLATFORMS).map(([category, platforms]) => ({
    label: t(`profile.categories.${category}`),
    options: platforms.map((platform) => ({
      value: platform,
      label: t(`profile.platforms.${platform}`),
    })),
  })),
)

function errorForLink(index: number): string | undefined {
  return props.errors[`social_links.${index}.url`]
}
</script>

<template>
  <BorderHeadingCard
    :icon="Radio"
    :title="t('profile.social_links')"
    :description="t('profile.social_links_desc')"
  >
    <div
      class="entry-list"
      v-auto-animate="{ duration: 300 }"
    >
      <div
        v-if="links.length === 0"
        class="list-empty"
      >
        {{ t('profile.support_no_entries') }}
      </div>
      <div
        v-for="(link, i) in links"
        :key="link._id"
        class="list-entry"
        v-auto-animate="{ duration: 300 }"
      >
        <div class="entry-item">
          <MadlinkSelectField
            :id="`social-platform-${link._id}`"
            class="entry-item__left"
            :model-value="link.platform"
            :placeholder="t('profile.platform')"
            :groups="platformGroups"
            :aria-label="t('profile.platform_for_row', { row: i + 1 })"
            @update:model-value="link.platform = $event"
          />
          <label
            :for="`social-url-${link._id}`"
            class="sr-only"
          >
            {{
              t(link.platform === 'email' ? 'profile.address_for_row' : 'profile.url_for_row', {
                platform: t(`profile.platforms.${link.platform}`),
                row: i + 1,
              })
            }}
          </label>
          <input
            :id="`social-url-${link._id}`"
            v-model="link.url"
            :type="link.platform === 'email' ? 'email' : 'url'"
            class="entry-item__input"
            :placeholder="link.platform === 'email' ? 'hello@example.com' : 'https://...'"
            :class="{ 'input-error': errorForLink(i) }"
          />
          <div class="entry-item__actions">
            <div>
              <button
                type="button"
                class="btn btn-ghost entry-item__btn"
                :aria-label="
                  t('profile.move_up', {
                    platform: t(`profile.platforms.${link.platform}`),
                    row: i + 1,
                  })
                "
                :disabled="i === 0"
                @click="moveLink(i, -1)"
              >
                <PhArrowUp
                  :size="16"
                  aria-hidden="true"
                />
              </button>
              <button
                type="button"
                class="btn btn-ghost entry-item__btn"
                :aria-label="
                  t('profile.move_down', {
                    platform: t(`profile.platforms.${link.platform}`),
                    row: i + 1,
                  })
                "
                :disabled="i === links.length - 1"
                @click="moveLink(i, 1)"
              >
                <PhArrowDown
                  :size="16"
                  aria-hidden="true"
                />
              </button>
            </div>
            <button
              type="button"
              class="btn btn-ghost entry-item__btn"
              :aria-label="
                t('profile.remove_link', {
                  platform: t(`profile.platforms.${link.platform}`),
                  row: i + 1,
                })
              "
              @click="removeLink(i)"
            >
              <PhX
                :size="16"
                aria-hidden="true"
              />
            </button>
          </div>
        </div>
        <span
          v-if="errorForLink(i)"
          class="form-error"
          >{{ errorForLink(i) }}</span
        >
      </div>
    </div>

    <button
      class="btn btn-secondary"
      style="margin-top: 16px"
      @click="addLink"
    >
      + {{ t('profile.add_social') }}
    </button>
  </BorderHeadingCard>
</template>
