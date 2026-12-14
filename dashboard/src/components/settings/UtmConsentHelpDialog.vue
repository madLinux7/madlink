<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  DialogContent,
  DialogDescription,
  DialogOverlay,
  DialogPortal,
  DialogRoot,
  DialogTitle,
  DialogTrigger,
} from 'reka-ui'
import DialogCloseButton from '@/components/ui/DialogCloseButton.vue'
import dialogDe from '@/assets/utm_dialog_de.webp'
import dialogEn from '@/assets/utm_dialog_en.webp'
import footerDe from '@/assets/marketing_preferences_de.webp'
import footerEn from '@/assets/marketing_preferences_en.webp'

const { locale, t } = useI18n()
const localized = computed(() =>
  locale.value === 'de'
    ? { dialog: dialogDe, dialogHeight: 376, footer: footerDe, lawLocale: 'DE' }
    : { dialog: dialogEn, dialogHeight: 358, footer: footerEn, lawLocale: 'EN' },
)
</script>

<template>
  <DialogRoot>
    <DialogTrigger as-child>
      <slot />
    </DialogTrigger>
    <DialogPortal>
      <DialogOverlay class="dialog-overlay" />
      <DialogContent class="dialog-content utm-help-dialog">
        <div class="dialog-header">
          <DialogTitle class="dialog-title">{{ t('utm_consent_help.title') }}</DialogTitle>
          <DialogCloseButton />
        </div>
        <DialogDescription>{{ t('utm_consent_help.recommended') }}</DialogDescription>
        <i18n-t
          keypath="utm_consent_help.trigger"
          tag="p"
          scope="global"
        >
          <template #fields>
            <code>utm_source</code>, <code>utm_medium</code>, <code>utm_campaign</code>,
            <code>utm_term</code>
          </template>
          <template #lastField><code>utm_content</code></template>
        </i18n-t>
        <section class="help-section">
          <h3>{{ t('utm_consent_help.disabled') }}</h3>
          <ul>
            <li>{{ t('utm_consent_help.default_count') }}</li>
            <li>{{ t('utm_consent_help.default_country') }}</li>
            <i18n-t
              keypath="utm_consent_help.internal"
              tag="li"
              scope="global"
            >
              <template #label
                ><u>{{ t('utm_consent_help.internal_label') }}</u></template
              >
            </i18n-t>
            <i18n-t
              keypath="utm_consent_help.forwarding"
              tag="li"
              scope="global"
            >
              <template #label
                ><u>{{ t('utm_consent_help.forwarding_label') }}</u></template
              >
              <template #source
                ><code>https://madl.ink/madlinux?utm_source=instagram</code></template
              >
              <template #target><code>https://madlinux.de</code></template>
              <template #destination
                ><code>https://madlinux.de?utm_source=instagram</code></template
              >
            </i18n-t>
          </ul>
        </section>
        <img
          :src="localized.dialog"
          :alt="t('utm_consent_help.dialog_alt')"
          width="765"
          :height="localized.dialogHeight"
        />
        <section class="help-section">
          <h3>{{ t('utm_consent_help.enabled') }}</h3>
          <ul>
            <li>{{ t('utm_consent_help.statistics_choice') }}</li>
            <li>{{ t('utm_consent_help.forwarding_choice') }}</li>
          </ul>
          <i18n-t
            keypath="utm_consent_help.footer"
            tag="p"
            scope="global"
          >
            <template #preferences
              ><strong>{{ t('utm_consent_help.preferences') }}</strong></template
            >
          </i18n-t>
        </section>
        <img
          :src="localized.footer"
          :alt="t('utm_consent_help.footer_alt')"
          width="341"
          height="102"
          style="justify-self: center"
        />
        <p>
          <strong>{{ t('utm_consent_help.personal_values') }}</strong>
        </p>
        <p>
          {{ t('utm_consent_help.more') }}
          <a
            class="dialog-reference-link"
            href="https://en.wikipedia.org/wiki/UTM_parameters"
            target="_blank"
            rel="noopener noreferrer"
            >{{ t('utm_consent_help.wikipedia') }}</a
          >
          ·
          <a
            class="dialog-reference-link"
            :href="`https://eur-lex.europa.eu/legal-content/${localized.lawLocale}/TXT/PDF/?uri=CELEX%3A32009L0136`"
            target="_blank"
            rel="noopener noreferrer"
            >{{ t('utm_consent_help.eu_law') }}</a
          >
        </p>
        <p>
          <em>{{ t('utm_consent_help.optional') }}</em>
        </p>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>

<style scoped>
.utm-help-dialog {
  display: grid;
  gap: 16px;
  width: min(90vw, 640px);
  max-height: min(85dvh, 760px);
  font-size: 14px;
  line-height: 1.5;
  overflow-wrap: anywhere;
}
.dialog-header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
}
.dialog-title {
  font-size: 18px;
  font-weight: 600;
}
.help-section {
  display: grid;
  gap: 8px;
}
.help-section h3 {
  font-size: inherit;
  font-weight: 600;
}
.help-section ul {
  display: grid;
  gap: 8px;
  padding-inline-start: 22px;
}
.utm-help-dialog img {
  display: block;
  max-width: 100%;
  height: auto;
}
</style>
