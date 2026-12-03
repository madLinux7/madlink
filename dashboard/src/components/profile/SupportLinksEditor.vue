<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import { PhArrowDown, PhArrowUp, PhHeart, PhX } from '@phosphor-icons/vue'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useDraftLinkRows } from '@/composables/useDraftLinkRows'
import { SUPPORT_PLATFORM_NAMES } from '@/utils/platforms'

import MadlinkSelectField from '@/components/ui/MadlinkSelectField.vue'

const props = defineProps<{
  errors: Record<string, string>
}>()

const { t } = useI18n()

const DONATION_PLATFORMS = ['kofi', 'paypal', 'patreon', 'buymeacoffee']
const CRYPTO_PLATFORMS = [
  'bitcoin',
  'ethereum',
  'litecoin',
  'dogecoin',
  'tron',
  'solana',
  'monero',
  'xrp',
  'xlm',
  'cardano',
  'polkadot',
  'polygon',
]

const { links, addLink, removeLink, moveLink } = useDraftLinkRows('support_links', 'kofi')
const platformGroups = computed(() => [
  {
    label: t('profile.donation_links'),
    options: DONATION_PLATFORMS.map((platform) => ({
      value: platform,
      label: SUPPORT_PLATFORM_NAMES[platform],
    })),
  },
  {
    label: 'Crypto',
    options: CRYPTO_PLATFORMS.map((platform) => ({
      value: platform,
      label: SUPPORT_PLATFORM_NAMES[platform],
    })),
  },
])

function errorForLink(index: number): string | undefined {
  return props.errors[`support_links.${index}.url`]
}
</script>

<template>
  <BorderHeadingCard
    :icon="PhHeart"
    :title="t('profile.support_links')"
    :description="t('profile.support_links_desc')"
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
        v-else
        v-for="(link, i) in links"
        :key="link._id"
        class="list-entry"
        v-auto-animate="{ duration: 300 }"
      >
        <div class="entry-item">
          <MadlinkSelectField
            :id="`support-platform-${link._id}`"
            class="entry-item__left"
            :model-value="link.platform"
            :placeholder="t('profile.platform')"
            :groups="platformGroups"
            :aria-label="t('profile.platform_for_row', { row: i + 1 })"
            @update:model-value="link.platform = $event"
          />
          <label
            :for="`support-url-${link._id}`"
            class="sr-only"
          >
            {{
              t(
                CRYPTO_PLATFORMS.includes(link.platform)
                  ? 'profile.address_for_row'
                  : 'profile.url_for_row',
                {
                  platform: SUPPORT_PLATFORM_NAMES[link.platform] ?? link.platform,
                  row: i + 1,
                },
              )
            }}
          </label>
          <input
            :id="`support-url-${link._id}`"
            v-model="link.url"
            type="text"
            class="entry-item__input"
            :placeholder="t('profile.support_placeholder')"
            :class="{ 'input-error': errorForLink(i) }"
          />
          <div class="entry-item__actions">
            <div>
              <button
                type="button"
                class="btn btn-ghost entry-item__btn"
                :aria-label="
                  t('profile.move_up', {
                    platform: SUPPORT_PLATFORM_NAMES[link.platform] ?? link.platform,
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
                    platform: SUPPORT_PLATFORM_NAMES[link.platform] ?? link.platform,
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
                  platform: SUPPORT_PLATFORM_NAMES[link.platform] ?? link.platform,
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
      + {{ t('profile.add_support') }}
    </button>
  </BorderHeadingCard>
</template>
