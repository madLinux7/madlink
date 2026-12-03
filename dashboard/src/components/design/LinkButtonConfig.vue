<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import MadlinkSwitch from '@/components/ui/MadlinkSwitch.vue'
import { computed, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { GamepadDirectional } from '@lucide/vue'
import { usePageDraftStore } from '@/stores/pageDraft'
import { useThemeStore } from '@/stores/theme'
import ButtonColorPicker from '@/components/links/ButtonColorPicker.vue'
import MadlinkSlider from '@/components/ui/MadlinkSlider.vue'
import { BUTTON_CUSTOM_FIELDS, resolveThemeConfig, themeDefaults } from '@/utils/themeConfig'
import { resolveThemeFontSelection } from '@/utils/fonts'
import type { LinkButtonConfig } from '@/types'

const { t } = useI18n()
const pageStore = usePageDraftStore()
const themeStore = useThemeStore()
const formLabelId = useId()
const typeLabelId = useId()
const shadowLabelId = useId()

/** Only show for themes that render link buttons */
const activeTheme = computed(() => {
  const themes = Array.isArray(themeStore.themes) ? themeStore.themes : []
  return themes.find((theme) => theme.slug === pageStore.page?.theme)
})

const buttonDefaults = computed(() => themeDefaults(activeTheme.value?.default_config).link_button)
const effectiveDesign = computed(() =>
  resolveThemeConfig(pageStore.page?.theme_config, activeTheme.value?.default_config),
)
const effectiveButton = computed(() => effectiveDesign.value.link_button)
const buttonFont = computed(() =>
  resolveThemeFontSelection(effectiveDesign.value.font.body, effectiveDesign.value.font.body),
)

const usesLinkButtons = computed(() => activeTheme.value?.link_type === 'link_button')

const customGapX = computed({
  get: () => pageStore.page?.theme_config?.link_button?.gap_x_custom ?? false,
  set: (value: boolean) => updateLinkButton('gap_x_custom', value),
})
const customGapY = computed({
  get: () => pageStore.page?.theme_config?.link_button?.gap_y_custom ?? false,
  set: (value: boolean) => updateLinkButton('gap_y_custom', value),
})

const gapX = computed({
  get: () => pageStore.page?.theme_config?.link_button?.gap_x ?? 0,
  set: (value: number) => updateLinkButton('gap_x', value),
})
const gapY = computed({
  get: () => pageStore.page?.theme_config?.link_button?.gap_y ?? 14,
  set: (value: number) => updateLinkButton('gap_y', value),
})
const buttonForm = computed(
  () => pageStore.page?.theme_config?.link_button?.form ?? buttonDefaults.value.form,
)
const shadowType = computed(
  () => pageStore.page?.theme_config?.link_button?.shadow_type ?? 'drop_right',
)
const buttonType = computed(
  () => pageStore.page?.theme_config?.link_button?.type ?? buttonDefaults.value.type,
)
const defaultColor = computed(
  () => pageStore.page?.theme_config?.link_button?.default_color ?? null,
)
const defaultTextColor = computed(
  () => pageStore.page?.theme_config?.link_button?.default_text_color ?? null,
)
const defaultShadowColor = computed(
  () => pageStore.page?.theme_config?.link_button?.shadow_color ?? null,
)

function updateLinkButton<Key extends keyof LinkButtonConfig>(
  key: Key,
  value: LinkButtonConfig[Key],
): void {
  const current = { ...pageStore.page?.theme_config?.link_button }
  if (value === true && key in BUTTON_CUSTOM_FIELDS) {
    const field = BUTTON_CUSTOM_FIELDS[key as keyof typeof BUTTON_CUSTOM_FIELDS]
    if (current[field] === undefined) {
      Object.assign(current, { [field]: buttonDefaults.value[field] })
    }
  }
  pageStore.patchPage(
    { theme_config: { link_button: { ...current, [key]: value } as LinkButtonConfig } },
    'immediate',
  )
}

const customColor = computed({
  get: () => pageStore.page?.theme_config?.link_button?.color_custom ?? false,
  set: (val) => {
    updateLinkButton('color_custom', val)
  },
})

const customTextColor = computed({
  get: () => pageStore.page?.theme_config?.link_button?.text_color_custom ?? false,
  set: (val) => {
    updateLinkButton('text_color_custom', val)
  },
})

const customShadowColor = computed({
  get: () => pageStore.page?.theme_config?.link_button?.shadow_color_custom ?? false,
  set: (val) => {
    updateLinkButton('shadow_color_custom', val)
  },
})

const customShadow = computed({
  get: () => pageStore.page?.theme_config?.link_button?.shadow_custom ?? false,
  set: (value: boolean) => updateLinkButton('shadow_custom', value),
})

const shadowOptions = computed(() => {
  const hasColor = effectiveButton.value.shadow_color
  const c = hasColor ?? 'rgba(0,0,0,0.9)'
  const plainC1 = hasColor ?? 'rgba(6,24,44,0.4)'
  const plainC2 = hasColor ?? 'rgba(6,24,44,0.65)'
  const mix = (percentage: number, fallback = '#000') =>
    `color-mix(in srgb, ${hasColor ?? fallback} ${percentage}%, transparent)`

  return [
    { value: 'none', shadow: 'none' },
    { value: 'drop_right', shadow: `4px 4px 0px ${c}` },
    { value: 'drop_left', shadow: `-4px 4px 0px ${c}` },
    {
      value: 'plain',
      shadow: `${plainC1} 0px 0px 0px 2px, ${plainC2} 0px 4px 6px -1px, rgba(255,255,255,0.08) 0px 1px 0px inset`,
    },
    {
      value: 'inset',
      shadow: `${mix(25, 'rgb(50,50,93)')} 0px 30px 60px -12px inset, ${mix(30)} 0px 18px 36px -18px inset`,
    },
    {
      value: 'glossy',
      shadow: `${mix(17)} 0px -23px 25px 0px inset, ${mix(15)} 0px -36px 30px 0px inset, ${mix(10)} 0px -79px 40px 0px inset, ${mix(6)} 0px 2px 1px, ${mix(9)} 0px 4px 2px, ${mix(9)} 0px 8px 4px, ${mix(9)} 0px 16px 8px, ${mix(9)} 0px 32px 16px`,
    },
    {
      value: 'lgbtq',
      shadow:
        'rgb(85,91,255) 0px 0px 0px 2px, rgb(31,193,27) 0px 0px 0px 4px, rgb(255,217,19) 0px 0px 0px 6px, rgb(255,156,85) 0px 0px 0px 8px, rgb(255,85,85) 0px 0px 0px 10px',
    },
  ] as const
})

const buttonSwatchColor = computed(() => {
  if (effectiveButton.value.default_color !== null) return effectiveButton.value.default_color

  const config = { ...activeTheme.value?.default_config, ...pageStore.page?.theme_config }
  const hasImageBackground =
    (config.background === 'profile_pic' && pageStore.page?.image_url) ||
    (config.background === 'custom' && pageStore.page?.background_url)
  const darkAccentGradients = [
    'black-rose',
    'after-the-rain',
    'rastafari',
    'summer-ice',
    'egg-shell',
  ]
  const gradientAccent = darkAccentGradients.includes(config.gradient ?? 'brand-default')
    ? '#1a1a2e'
    : '#ffffff'
  const computedAccent = pageStore.page?.theme_config?.computed_accent_color
  const staticAccent = activeTheme.value?.static_accent
  let accent = hasImageBackground ? (computedAccent ?? '#ffffff') : gradientAccent
  if (staticAccent) accent = staticAccent === 'dark' ? '#1a1a2e' : '#ffffff'
  if (config.accent_color_active && config.accent_color) accent = config.accent_color
  const backgroundAccent = hasImageBackground ? (computedAccent ?? accent) : gradientAccent

  return accent === '#ffffff' || accent === '#1a1a2e' ? accent : backgroundAccent
})

function contrastTextColor(color: string): string {
  if (/^[a-z]+$/i.test(color)) {
    const darkColors = [
      'black',
      'blue',
      'blueviolet',
      'brown',
      'crimson',
      'darkblue',
      'darkgreen',
      'darkmagenta',
      'darkolivegreen',
      'darkorchid',
      'darkred',
      'darkslateblue',
      'darkslategray',
      'darkslategrey',
      'darkviolet',
      'dimgray',
      'dimgrey',
      'firebrick',
      'forestgreen',
      'green',
      'indigo',
      'maroon',
      'mediumblue',
      'mediumvioletred',
      'midnightblue',
      'navy',
      'purple',
      'rebeccapurple',
      'royalblue',
      'saddlebrown',
      'seagreen',
      'sienna',
      'slateblue',
      'teal',
    ]
    return darkColors.includes(color.toLowerCase()) ? '#ffffff' : '#1a1a2e'
  }
  const context = document.createElement('canvas').getContext('2d')
  if (!context) return '#1a1a2e'
  context.fillStyle = color
  const normalized = context.fillStyle.toString()
  const channels = normalized.startsWith('#')
    ? [1, 3, 5].map((offset) => parseInt(normalized.slice(offset, offset + 2), 16) / 255)
    : (normalized.match(/[\d.]+/g) ?? []).slice(0, 3).map((channel) => Number(channel) / 255)
  const linear = channels.map((channel) =>
    channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4,
  )
  const luminance = 0.2126 * linear[0] + 0.7152 * linear[1] + 0.0722 * linear[2]
  return 1.05 / (luminance + 0.05) >= (luminance + 0.05) / 0.059 ? '#ffffff' : '#1a1a2e'
}

const buttonSwatchTextColor = computed(
  () => effectiveButton.value.default_text_color ?? contrastTextColor(buttonSwatchColor.value),
)

function getSwatchStyle(boxShadow: string, shadow: LinkButtonConfig['shadow_type']) {
  const outlined = buttonType.value === 'outlined'
  const hasBorder = shadow === 'drop_right' || shadow === 'drop_left'
  return {
    boxShadow,
    background: outlined ? 'rgba(255,255,255,0.1)' : buttonSwatchColor.value,
    backdropFilter: outlined ? 'blur(3px)' : 'none',
    color: outlined ? buttonSwatchColor.value : buttonSwatchTextColor.value,
    border: hasBorder
      ? `2px solid ${effectiveButton.value.shadow_color ?? '#000000'}`
      : outlined
        ? `3px solid ${buttonSwatchColor.value}`
        : 'none',
    borderRadius: buttonForm.value === 'rounded' ? '30px' : '0',
    fontFamily: `'${buttonFont.value.family}'`,
    fontWeight: buttonFont.value.weight,
    fontStyle: buttonFont.value.style,
  }
}
</script>

<template>
  <BorderHeadingCard
    :icon="GamepadDirectional"
    :title="t('theme.link_button_title')"
    :description="t('theme.link_button_desc')"
    v-if="usesLinkButtons"
    :style="{ '--button-swatch-color': buttonSwatchColor }"
  >
    <!-- Button Form toggle -->
    <div class="config-field">
      <span
        :id="formLabelId"
        class="madlink-dense-label"
        >{{ t('theme.link_button_form') }}</span
      >
      <div
        class="toggle-group"
        role="group"
        :aria-labelledby="formLabelId"
      >
        <button
          type="button"
          class="toggle-btn"
          :aria-pressed="buttonForm === 'rounded'"
          :class="{ 'toggle-btn--active': buttonForm === 'rounded' }"
          @click="updateLinkButton('form', 'rounded')"
        >
          <span
            class="toggle-preview toggle-preview--rounded"
            aria-hidden="true"
          />
          {{ t('theme.link_button_form_rounded') }}
        </button>
        <button
          type="button"
          class="toggle-btn"
          :aria-pressed="buttonForm === 'rect'"
          :class="{ 'toggle-btn--active': buttonForm === 'rect' }"
          @click="updateLinkButton('form', 'rect')"
        >
          <span
            class="toggle-preview toggle-preview--rect"
            aria-hidden="true"
          />
          {{ t('theme.link_button_form_rect') }}
        </button>
      </div>
    </div>

    <!-- Button Type toggle (filled/outlined) -->
    <div class="config-field">
      <span
        :id="typeLabelId"
        class="madlink-dense-label"
        >{{ t('theme.link_button_type') }}</span
      >
      <div
        class="toggle-group"
        role="group"
        :aria-labelledby="typeLabelId"
      >
        <button
          type="button"
          class="toggle-btn"
          :aria-pressed="buttonType === 'filled'"
          :class="{ 'toggle-btn--active': buttonType === 'filled' }"
          @click="updateLinkButton('type', 'filled')"
        >
          <span
            class="toggle-preview toggle-preview--filled"
            aria-hidden="true"
          />
          {{ t('theme.link_button_type_filled') }}
        </button>
        <button
          type="button"
          class="toggle-btn"
          :aria-pressed="buttonType === 'outlined'"
          :class="{ 'toggle-btn--active': buttonType === 'outlined' }"
          @click="updateLinkButton('type', 'outlined')"
        >
          <span
            class="toggle-preview toggle-preview--outlined"
            aria-hidden="true"
          />
          {{ t('theme.link_button_type_outlined') }}
        </button>
      </div>
    </div>

    <!-- Global default color -->
    <div class="config-field">
      <div class="config-field__header">
        <label class="madlink-dense-label">
          {{ t('theme.link_button_default_color') }}
        </label>
        <div class="color-global-switch">
          <label
            for="color-global-switch"
            class="switch-label"
          >
            {{ customColor ? t('theme.config_custom') : t('theme.config_standard') }}
          </label>
          <MadlinkSwitch
            v-model="customColor"
            id="color-global-switch"
          />
        </div>
      </div>
      <Transition name="collapse">
        <div v-if="customColor">
          <ButtonColorPicker
            :model-value="defaultColor"
            immediate
            @update:model-value="updateLinkButton('default_color', $event)"
          />
        </div>
      </Transition>
    </div>

    <!-- Global default text color -->
    <div class="config-field">
      <div class="config-field__header">
        <label class="madlink-dense-label">{{ t('theme.link_button_default_text_color') }}</label>
        <div class="color-global-switch">
          <label
            for="text-color-global-switch"
            class="switch-label"
          >
            {{ customTextColor ? t('theme.config_custom') : t('theme.config_standard') }}
          </label>
          <MadlinkSwitch
            v-model="customTextColor"
            id="text-color-global-switch"
          />
        </div>
      </div>
      <Transition name="collapse">
        <div v-if="customTextColor">
          <ButtonColorPicker
            :model-value="defaultTextColor"
            immediate
            @update:model-value="updateLinkButton('default_text_color', $event)"
          />
        </div>
      </Transition>
    </div>

    <div class="config-field">
      <div class="config-field__header">
        <span
          id="link-button-gap-x-label"
          class="madlink-dense-label"
        >
          {{ t('theme.link_button_gap_x') }}
        </span>
        <div class="color-global-switch">
          <label
            for="gap-x-custom-switch"
            class="switch-label"
          >
            {{ customGapX ? t('theme.config_custom') : t('theme.config_standard') }}
          </label>
          <MadlinkSwitch
            id="gap-x-custom-switch"
            v-model="customGapX"
            aria-labelledby="link-button-gap-x-label"
          />
        </div>
      </div>
      <Transition name="collapse">
        <div v-if="customGapX">
          <MadlinkSlider
            id="link-button-gap-x"
            v-model="gapX"
            labelledby="link-button-gap-x-label"
            :min="0"
            :max="152"
            :step="1"
            suffix="px"
          />
        </div>
      </Transition>
    </div>

    <div class="config-field">
      <div class="config-field__header">
        <span
          id="link-button-gap-y-label"
          class="madlink-dense-label"
        >
          {{ t('theme.link_button_gap_y') }}
        </span>
        <div class="color-global-switch">
          <label
            for="gap-y-custom-switch"
            class="switch-label"
          >
            {{ customGapY ? t('theme.config_custom') : t('theme.config_standard') }}
          </label>
          <MadlinkSwitch
            id="gap-y-custom-switch"
            v-model="customGapY"
            aria-labelledby="link-button-gap-y-label"
          />
        </div>
      </div>
      <Transition name="collapse">
        <div v-if="customGapY">
          <MadlinkSlider
            id="link-button-gap-y"
            v-model="gapY"
            labelledby="link-button-gap-y-label"
            :min="8"
            :max="72"
            :step="1"
            suffix="px"
          />
        </div>
      </Transition>
    </div>

    <!-- Shadow Type grid -->
    <div class="config-field">
      <div class="config-field__header">
        <span
          :id="shadowLabelId"
          class="madlink-dense-label"
          >{{ t('theme.link_button_shadow') }}</span
        >
        <div class="shadow-switch">
          <label
            for="shadow-switch"
            class="switch-label"
          >
            {{ customShadow ? t('theme.config_custom') : t('theme.config_standard') }}
          </label>
          <MadlinkSwitch
            id="shadow-switch"
            v-model="customShadow"
          />
        </div>
      </div>
      <Transition name="collapse">
        <div v-if="customShadow">
          <div
            class="shadow-grid"
            role="group"
            :aria-labelledby="shadowLabelId"
          >
            <button
              v-for="opt in shadowOptions"
              :key="opt.value"
              type="button"
              class="shadow-swatch"
              :aria-pressed="shadowType === opt.value"
              :class="{ 'shadow-swatch--active': shadowType === opt.value }"
              :title="t(`theme.shadow_${opt.value}`)"
              @click="updateLinkButton('shadow_type', opt.value)"
            >
              <span
                class="shadow-swatch__preview"
                :style="getSwatchStyle(opt.shadow, opt.value)"
                aria-hidden="true"
              >
                ABC
              </span>
              <span class="shadow-swatch__label">{{ t(`theme.shadow_${opt.value}`) }}</span>
            </button>
          </div>
        </div>
      </Transition>
    </div>

    <!-- Shadow color -->
    <div class="config-field">
      <div class="config-field__header">
        <label class="madlink-dense-label">{{ t('theme.link_button_shadow_color') }}</label>
        <div class="color-global-switch">
          <label
            for="shadow-color-global-switch"
            class="switch-label"
          >
            {{ customShadowColor ? t('theme.config_custom') : t('theme.config_standard') }}
          </label>
          <MadlinkSwitch
            v-model="customShadowColor"
            id="shadow-color-global-switch"
          />
        </div>
      </div>
      <Transition name="collapse">
        <div v-if="customShadowColor">
          <ButtonColorPicker
            :model-value="defaultShadowColor"
            immediate
            @update:model-value="updateLinkButton('shadow_color', $event)"
          />
        </div>
      </Transition>
    </div>
  </BorderHeadingCard>
</template>

<style scoped>
/* Button type toggle */
.toggle-group {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px;
  margin-top: 8px;
}

.toggle-btn {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  padding: 10px;
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  background: var(--muted);
  font-size: 12px;
  font-weight: 500;
  color: var(--foreground);
  cursor: pointer;
  transition:
    border-color var(--transition),
    color var(--transition);
}

.toggle-btn:hover {
  border-color: var(--ring);
  color: var(--foreground);
}

.toggle-btn--active {
  border-color: var(--primary) !important;
  color: var(--foreground);
}

.toggle-preview {
  display: block;
  width: 48px;
  height: 20px;
  flex-shrink: 0;
}

.toggle-preview--rounded {
  border-radius: 30px;
  background: var(--button-swatch-color);
}

.toggle-preview--rect {
  border-radius: 0;
  background: var(--button-swatch-color);
}

.toggle-preview--filled {
  border-radius: var(--radius-sm);
  background: var(--button-swatch-color);
}

.toggle-preview--outlined {
  border: 2px solid var(--button-swatch-color);
  border-radius: var(--radius-sm);
}

/* Shadow type grid */
.shadow-grid {
  display: grid;
  margin-top: 8px;
  grid-template-columns: repeat(auto-fill, minmax(80px, 1fr));
  gap: 8px;
}

.shadow-swatch {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  padding: 16px 6px;
  border: 2px solid var(--border);
  border-radius: var(--radius-md);
  background: var(--muted);
  cursor: pointer;
  transition:
    background var(--transition),
    border-color var(--transition);
}

.shadow-swatch:hover {
  background: var(--surface-hover);
  border-color: var(--ring);
}

.shadow-swatch--active {
  border-color: var(--primary);
}

.shadow-swatch__preview {
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 10px;
  font-weight: 700;
  width: 48px;
  height: 20px;
  border-radius: 6px;
  background: var(--plain-button-background);
  margin-bottom: 4px;
}

.shadow-swatch__label {
  position: relative;
  z-index: 1;
  background: inherit;
  font-size: 10px;
  font-weight: 500;
  color: var(--foreground);
  text-align: center;
  line-height: 1.2;
  margin-top: 8px;
}

.dark .shadow-swatch__label {
  color: var(--muted-foreground);
}

/* Global color toggle & shadow toggle */
.color-global-switch,
.shadow-switch {
  display: flex;
  align-items: center;
  gap: 8px;
}
</style>
