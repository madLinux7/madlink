<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { MarketplaceTheme, ThemeUsage } from '@/api/themeMarketplace'
import DisabledReasonTooltip from '@/components/ui/DisabledReasonTooltip.vue'
import MadlinkSelectField from '@/components/ui/MadlinkSelectField.vue'
import ThemeGallery from './ThemeGallery.vue'
import { useThemePresentation } from '@/composables/useThemePresentation'
import ThemeVerificationStatus from '@/components/design/ThemeVerificationStatus.vue'

const props = defineProps<{
  versionTarget?: HTMLElement | null
  theme: MarketplaceTheme
  readOnly: boolean
  busy: boolean
  usage: ThemeUsage | null
}>()
const selectedVersion = defineModel<string>('selectedVersion', { required: true })
defineEmits<{ install: [version: number]; uninstall: []; use: []; usage: [] }>()
const { t, locale } = useI18n()
const checkedAt = computed(() =>
  props.theme.installed?.checked_at
    ? new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium', timeStyle: 'short' }).format(
        new Date(props.theme.installed.checked_at),
      )
    : null,
)
const version = computed(() =>
  selectedVersion.value === 'installed'
    ? undefined
    : props.theme.versions.find((entry) => entry.theme_version === Number(selectedVersion.value)),
)
const selection = computed(() =>
  selectedVersion.value === 'installed'
    ? { source: 'installed' as const }
    : { source: 'catalog' as const, theme_version: Number(selectedVersion.value) },
)
const {
  presentation,
  loading: presentationLoading,
  unavailable,
} = useThemePresentation(
  () => props.theme.slug,
  () => selection.value,
  locale,
  () => props.theme,
)
const versionOptions = computed(() => [
  ...(props.theme.installed
    ? [
        {
          value: 'installed',
          label: t('marketplace.installed_version', {
            version: props.theme.installed.theme_version,
          }),
        },
      ]
    : []),
  ...props.theme.versions.map((entry) => ({
    value: String(entry.theme_version),
    label: String(entry.theme_version),
  })),
])
const metadata = computed(() =>
  selectedVersion.value === 'installed' ? props.theme.installed : version.value,
)
</script>

<template>
  <article
    class="v-stack detail"
    :class="{ 'presentation-pending': presentationLoading }"
    :aria-busy="presentationLoading"
  >
    <ThemeGallery
      :key="selectedVersion"
      :images="presentation?.gallery ?? []"
      class="detail-preview"
    />
    <Transition
      name="collapse"
      mode="out-in"
    >
      <p
        v-if="presentationLoading"
        role="status"
      >
        {{ t('common.loading') }}
      </p>
      <p
        v-else-if="unavailable"
        role="status"
      >
        {{ t('marketplace.presentation_unavailable') }}
      </p>
      <div
        v-else-if="presentation?.readme_html"
        class="theme-readme"
        :lang="presentation.readme_language ?? undefined"
        v-html="presentation.readme_html"
      />
      <p v-else>{{ t('marketplace.readme_empty') }}</p>
    </Transition>
    <div class="detail-information">
      <div class="v-stack detail-versions">
        <ThemeVerificationStatus
          v-if="
            selectedVersion === 'installed' &&
            theme.installed &&
            (!theme.installed.verified || theme.installed.available_theme_version)
          "
          :theme="theme.installed"
          hide-origin
          hide-verified
          hide-checked-at
        />
        <p v-if="!theme.installed">
          {{ t('marketplace.not_installed')
          }}<template v-if="theme.origin !== 'official'">
            · {{ t(`theme.origin_${theme.origin}`) }}</template
          >
        </p>
        <Teleport
          :to="versionTarget ?? 'body'"
          :disabled="!versionTarget"
        >
          <MadlinkSelectField
            v-if="theme.versions.length"
            v-model="selectedVersion"
            :aria-label="t('marketplace.catalog_version')"
            :placeholder="t('marketplace.catalog_version')"
            :options="versionOptions"
            :disabled="busy"
            :content-layer="204"
            content-class="marketplace-select"
          />
        </Teleport>
      </div>
      <dl class="detail-metadata">
        <dt>{{ t('marketplace.repository') }}</dt>
        <dd>
          <a
            v-if="metadata?.repository_url"
            :href="metadata.repository_url"
            target="_blank"
            rel="noopener noreferrer"
            >{{ metadata.repository_url }}</a
          ><template v-else>{{ t('marketplace.metadata_missing') }}</template>
        </dd>
        <dt>{{ t('marketplace.license') }}</dt>
        <dd>{{ metadata?.license ?? t('marketplace.metadata_missing') }}</dd>
        <dt>{{ t('marketplace.compatibility') }}</dt>
        <dd>{{ metadata?.madlink_min_version ?? t('marketplace.metadata_missing') }}</dd>
        <dt>{{ t('marketplace.author') }}</dt>
        <dd>{{ metadata?.author ?? t('marketplace.metadata_missing') }}</dd>
      </dl>
    </div>
    <p v-if="version && !version.metadata_available">{{ t('marketplace.metadata_missing') }}</p>
    <p v-else-if="version && !version.compatible">{{ t('marketplace.incompatible') }}</p>
    <div class="detail-footer">
      <Transition name="collapse">
        <div
          v-if="!readOnly"
          class="v-stack footer-actions"
        >
          <div class="detail-actions">
            <button
              v-if="version?.can_install && theme.actions.install"
              class="btn btn-primary"
              :disabled="busy"
              @click="$emit('install', version!.theme_version)"
            >
              {{ t('marketplace.install') }}
            </button>
            <button
              v-if="theme.installed && theme.installed_valid"
              class="btn btn-primary"
              :disabled="busy"
              @click="$emit('use')"
            >
              {{
                selectedVersion !== 'installed'
                  ? t('marketplace.use_installed', { version: theme.installed.theme_version })
                  : t('marketplace.use')
              }}
            </button>
            <button
              v-if="theme.actions.uninstall"
              class="btn btn-secondary usage-button"
              :disabled="busy"
              @click="$emit('usage')"
            >
              {{ t('marketplace.usage') }}
            </button>
            <DisabledReasonTooltip
              v-if="theme.core"
              :content-layer="210"
              :reason="t('marketplace.builtin_reason')"
            >
              <button
                type="button"
                class="btn builtin-uninstall"
                disabled
              >
                {{ t('marketplace.uninstall') }}
              </button>
            </DisabledReasonTooltip>
            <button
              v-else-if="theme.actions.uninstall"
              class="btn btn-danger"
              :disabled="busy"
              @click="$emit('uninstall')"
            >
              {{ t('marketplace.uninstall') }}
            </button>
          </div>
          <Transition name="collapse">
            <div
              v-if="usage"
              class="v-stack"
            >
              <ol
                v-if="usage.pages.length"
                class="numbered-list"
              >
                <li
                  v-for="page in usage.pages"
                  :key="page.id"
                >
                  {{ page.title }} /{{ page.slug }}
                </li>
              </ol>
              <p v-if="usage.foreign_usage">{{ t('marketplace.foreign_usage') }}</p>
              <p v-if="!usage.pages.length && !usage.foreign_usage">
                {{ t('marketplace.unused') }}
              </p>
            </div>
          </Transition>
        </div>
      </Transition>
      <p
        v-if="checkedAt && selectedVersion === 'installed'"
        class="detail-checked-at"
      >
        {{ t('theme.last_checked', { date: checkedAt }) }}
      </p>
    </div>
  </article>
</template>

<style scoped>
.presentation-pending .theme-readme,
.theme-readme.collapse-leave-active {
  visibility: hidden;
}
.detail {
  min-width: 0;
  font-size: 1rem;
}
.theme-readme {
  line-height: 1.6;
  overflow-wrap: anywhere;
  min-width: 0;
  margin: 10px 0;
}
.theme-readme :deep(:is(h1, h2, h3, h4, h5, h6)) {
  margin-block: 1.25em 0.5em;
  line-height: 1.3;
}
.theme-readme :deep(h1) {
  font-size: 1.571429rem;
}
.theme-readme :deep(h2) {
  font-size: 1.357143rem;
}
.theme-readme :deep(h3) {
  font-size: 1.214286rem;
}
.theme-readme :deep(h4) {
  font-size: 1rem;
}
.theme-readme :deep(h5) {
  font-size: 1.071429rem;
}
.theme-readme :deep(h6) {
  font-size: 1rem;
}
.theme-readme :deep(:is(p, ul, ol, blockquote, pre, table)) {
  margin-block: 0 0.75em;
}
.theme-readme > :deep(:first-child) {
  margin-top: 0;
}
.theme-readme > :deep(:last-child) {
  margin-bottom: 0;
}
.theme-readme :deep(img) {
  max-width: 100%;
  height: auto;
}
.theme-readme :deep(pre) {
  max-width: 100%;
  overflow-x: auto;
}
.theme-readme :deep(table) {
  display: block;
  max-width: 100%;
  overflow-x: auto;
}
.theme-readme :deep(a) {
  color: var(--primary);
  text-decoration: underline;
}
.detail :deep(.theme-status) {
  font-size: 0.928571rem;
}
.detail :deep(button) {
  min-height: 3.143rem;
}
.detail :deep(:focus-visible) {
  outline: 2px solid var(--ring);
  box-shadow: 0 0 0 1px var(--foreground);
  outline-offset: 2px;
}
.detail-preview {
  width: 100%;
  flex-shrink: 0;
  border-radius: var(--radius-md);
}
.detail-information {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  align-items: start;
  gap: 1.5rem;
}
.detail-versions {
  min-width: 0;
}
.detail-versions:empty {
  display: none;
}
.detail-footer {
  position: sticky;
  bottom: 0;
  z-index: 1;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  padding-block: 1rem;
  border-top: 1px solid var(--border);
  background: var(--popover);
}
.footer-actions {
  min-width: 0;
}
.detail-checked-at {
  margin-left: auto;
  color: var(--muted-foreground);
  font-size: 0.928571rem;
  text-align: right;
}
.detail-metadata {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr);
  gap: 12px;
  margin: 0;
  font-size: 0.928571rem;
}
.detail-metadata dt {
  color: var(--muted-foreground);
}
.detail-metadata dd {
  margin: 0;
  overflow-wrap: anywhere;
}
.builtin-uninstall:disabled {
  border: 1px solid var(--border);
  background: transparent;
  color: var(--muted-foreground);
  opacity: 1;
}
.detail-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}
@media (max-width: 639px) {
  .detail-footer {
    flex-direction: column;
    align-items: stretch;
  }
  .detail-checked-at {
    margin-left: 0;
  }
  .detail-information {
    grid-template-columns: minmax(0, 1fr);
    gap: 1.5rem;
  }
  .detail-checked-at {
    align-self: flex-start;
    text-align: left;
  }
  .detail-actions {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .detail-actions > * {
    min-width: 0;
  }
  .detail-actions :deep(.btn) {
    width: 100%;
    justify-content: center;
    white-space: normal;
  }
  .usage-button {
    grid-column: 1 / -1;
    order: 1;
  }
}
@media (max-width: 480px) {
  .detail-metadata {
    grid-template-columns: 1fr;
    gap: 6px;
  }
  .detail-metadata dd {
    margin-bottom: 8px;
  }
  .detail-actions .btn {
    width: 100%;
    justify-content: center;
  }
}
</style>
