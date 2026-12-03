<script setup lang="ts">
import { ref, computed, watch, onUnmounted } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  ColorAreaRoot,
  ColorAreaArea,
  ColorAreaThumb,
  ColorSliderRoot,
  ColorSliderTrack,
  ColorSliderThumb,
  ColorFieldRoot,
  ColorFieldInput,
  PopoverRoot,
  PopoverTrigger,
  PopoverContent,
  PopoverPortal,
  parseColor,
  colorToString,
  convertToHsl,
  type Color,
} from 'reka-ui'

const swatchGroups = [
  { name: 'Red', colors: ['#FFA2A2', '#FB2C36', '#C11007', '#82181A'] },
  { name: 'Orange', colors: ['#FFB86A', '#FF692A', '#CA3519', '#7E2A0C'] },
  { name: 'Amber', colors: ['#FFD230', '#FE9A37', '#E1712B', '#7B3306'] },
  { name: 'Yellow', colors: ['#FFDF20', '#F0B13B', '#A65F1B', '#733E0A'] },
  { name: 'Lime', colors: ['#BBF451', '#7CCF35', '#5EA529', '#35530E'] },
  { name: 'Green', colors: ['#7BF1A8', '#31C950', '#178236', '#0D542B'] },
  { name: 'Emerald', colors: ['#5EE9B5', '#37BC7D', '#1F7A55', '#034F3B'] },
  { name: 'Teal', colors: ['#46ECD5', '#36BBA7', '#18786F', '#0B4F4A'] },
  { name: 'Cyan', colors: ['#53EAFD', '#3BB8DB', '#1A7595', '#053345'] },
  { name: 'Sky', colors: ['#74D4FF', '#34A6F4', '#1C69A8', '#024A70'] },
  { name: 'Blue', colors: ['#8EC5FF', '#2B7FFF', '#1447E6', '#1C398E'] },
  { name: 'Indigo', colors: ['#A3B3FF', '#615FFF', '#432DD7', '#312C85'] },
  { name: 'Violet', colors: ['#C4B4FF', '#8E51FF', '#7008E7', '#4D179A'] },
  { name: 'Purple', colors: ['#DAB2FF', '#AD46FF', '#8207DB', '#59168B'] },
  { name: 'Fuchsia', colors: ['#F4A8FF', '#C81CDE', '#8A0194', '#4B004F'] },
  { name: 'Pink', colors: ['#FDA5D5', '#E61876', '#A30C4C', '#510424'] },
  { name: 'Rose', colors: ['#FFA1AD', '#EC253F', '#A50C36', '#4D0218'] },
  { name: 'Grayscale', colors: ['#FFFFFF', '#A3A3A3', '#525252', '#000000'] },
]

const props = withDefaults(defineProps<{ modelValue: string | null; immediate?: boolean }>(), {
  immediate: false,
})
const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>()

const { t } = useI18n()

const customColor = ref<Color>(
  props.modelValue ? parseColor(props.modelValue) : parseColor('#FFFFFFD9'),
)

watch(
  () => props.modelValue,
  (v) => {
    if (v) customColor.value = parseColor(v)
  },
)

const isSelected = computed(
  () => (color: string) => props.modelValue?.toLowerCase() === color.toLowerCase(),
)

/** Uppercase hex display value */
const hexDisplay = computed(() => {
  if (!props.modelValue) return ''
  return props.modelValue.toUpperCase()
})

/** Uppercase hex from local color (for header display while dragging) */
const localHexDisplay = computed(() => colorToString(customColor.value, 'hex').toUpperCase())

function hexToRgb(hex: string) {
  const h = hex.replace('#', '')
  if (h.length === 3) {
    return [parseInt(h[0] + h[0], 16), parseInt(h[1] + h[1], 16), parseInt(h[2] + h[2], 16)]
  }
  return [
    parseInt(h.substring(0, 2), 16) || 0,
    parseInt(h.substring(2, 4), 16) || 0,
    parseInt(h.substring(4, 6), 16) || 0,
  ]
}

function getColorDistance(rgb1: number[], rgb2: number[]) {
  return Math.sqrt(
    Math.pow(rgb1[0] - rgb2[0], 2) +
      Math.pow(rgb1[1] - rgb2[1], 2) +
      Math.pow(rgb1[2] - rgb2[2], 2),
  )
}

const colorLabel = computed(() => {
  const currentHex = colorToString(customColor.value, 'hex')
  const currentRgb = hexToRgb(currentHex)

  let minDistance = Infinity
  let closestName = 'Color'

  for (const group of swatchGroups) {
    for (const color of group.colors) {
      const rgb = hexToRgb(color)
      const dist = getColorDistance(currentRgb, rgb)
      if (dist < minDistance) {
        minDistance = dist
        closestName = group.name
      }
    }
  }

  return closestName
})

/** HSL channel values for the "Values" row */
const hslValues = computed(() => {
  const hsl = convertToHsl(customColor.value)
  return {
    h: Math.round(hsl.h),
    s: Math.round(hsl.s),
    l: Math.round(hsl.l),
  }
})

/** Debounce timer — update local color immediately, but only emit after 1s idle */
let emitTimer: ReturnType<typeof setTimeout> | null = null

onUnmounted(() => {
  if (emitTimer) clearTimeout(emitTimer)
})

function debouncedEmit(val: string) {
  if (emitTimer) clearTimeout(emitTimer)
  emitTimer = setTimeout(() => emit('update:modelValue', val), 1000)
}

function emitColor(val: string): void {
  if (props.immediate) {
    if (emitTimer) clearTimeout(emitTimer)
    emit('update:modelValue', val)
    return
  }

  debouncedEmit(val)
}

function selectSwatch(color: string) {
  customColor.value = parseColor(color)
  // Swatches emit immediately — no debounce needed
  if (emitTimer) clearTimeout(emitTimer)
  emit('update:modelValue', color)
}

/**
 * Called by ColorArea / ColorSlider via @update:color (receives Color object).
 * Updates local state instantly for smooth dragging — no string parsing, no feedback loop.
 */
function onLocalColorUpdate(color: Color) {
  customColor.value = color
}

/**
 * Called by ColorArea / ColorSlider via @change-end (fires once on mouse-up).
 * Emits at the interaction boundary, using the configured emission policy.
 */
function onInteractionEnd(val: string) {
  emitColor(val)
}

/**
 * Called by ColorFieldRoot via @update:color.
 * Field has no changeEnd event, so apply the configured emission policy here.
 */
function onFieldColorUpdate(color: Color) {
  customColor.value = color
  emitColor(colorToString(color, 'hex'))
}
</script>

<template>
  <div class="color-picker">
    <!-- Swatch grid -->
    <div class="swatch-grid">
      <button
        v-for="group in swatchGroups"
        :key="group.name"
        class="swatch-group"
      >
        <button
          v-for="color in group.colors"
          :key="color"
          class="swatch"
          :class="{ 'swatch--active': isSelected(color) }"
          :style="{ background: color }"
          :title="`${group.name}: ${color}`"
          @click="selectSwatch(color)"
        />
      </button>
    </div>

    <!-- Popover color trigger + picker -->
    <PopoverRoot>
      <PopoverTrigger as-child>
        <button class="color-trigger">
          <span
            class="color-trigger__swatch"
            :style="{ background: modelValue || '#FFFFFFD9' }"
          />
          <span class="color-trigger__hex">{{ hexDisplay || '#FFFFFFD9' }}</span>
        </button>
      </PopoverTrigger>

      <PopoverPortal>
        <PopoverContent
          class="popover-content"
          :side-offset="8"
          side="bottom"
          align="start"
        >
          <!-- Color header -->
          <div class="popover-header">
            <span
              class="popover-header__swatch"
              :style="{ background: localHexDisplay }"
            />
            <div class="popover-header__info">
              <span class="popover-header__label">{{ colorLabel }}</span>
              <span class="popover-header__value">{{ localHexDisplay }}</span>
            </div>
          </div>

          <!-- Color Area (saturation x lightness) -->
          <ColorAreaRoot
            v-slot="{ style }"
            :model-value="customColor"
            color-space="hsl"
            x-channel="saturation"
            y-channel="lightness"
            class="color-area-root"
            @update:color="onLocalColorUpdate"
            @change-end="onInteractionEnd"
          >
            <ColorAreaArea
              class="color-area"
              :style="style"
            >
              <ColorAreaThumb class="color-area-thumb" />
            </ColorAreaArea>
          </ColorAreaRoot>

          <!-- Hue slider -->
          <div class="slider-section">
            <span class="slider-label">{{ t('links.color_hue') }}</span>
            <ColorSliderRoot
              :model-value="customColor"
              color-space="hsl"
              channel="hue"
              class="color-slider-root"
              @update:color="onLocalColorUpdate"
              @change-end="onInteractionEnd"
            >
              <ColorSliderTrack class="color-slider-track" />
              <ColorSliderThumb class="color-slider-thumb" />
            </ColorSliderRoot>
          </div>

          <!-- Alpha slider -->
          <div class="slider-section">
            <span class="slider-label">{{ t('links.color_alpha') }}</span>
            <ColorSliderRoot
              :model-value="customColor"
              color-space="hsl"
              channel="alpha"
              class="color-slider-root color-slider-root--alpha"
              @update:color="onLocalColorUpdate"
              @change-end="onInteractionEnd"
            >
              <ColorSliderTrack class="color-slider-track" />
              <ColorSliderThumb class="color-slider-thumb" />
            </ColorSliderRoot>
          </div>

          <!-- Values row -->
          <div class="values-section">
            <span class="slider-label">{{ t('links.color_values') }}</span>
            <div class="values-row">
              <ColorFieldRoot
                :model-value="customColor"
                @update:color="onFieldColorUpdate"
              >
                <ColorFieldInput class="value-input value-input--hex" />
              </ColorFieldRoot>
              <div class="value-chip">{{ hslValues.h }}</div>
              <div class="value-chip">{{ hslValues.s }}</div>
              <div class="value-chip">{{ hslValues.l }}</div>
            </div>
          </div>
        </PopoverContent>
      </PopoverPortal>
    </PopoverRoot>
  </div>
</template>

<style scoped>
.color-picker {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

/* Swatch grid */
.swatch-grid {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.swatch-group {
  display: flex;
  gap: 6px;
  padding: 0;
  background: none;
  border: none;
}

.swatch {
  width: 22px;
  height: 22px;
  border-radius: 3px;
  border: 2px solid transparent;
  cursor: pointer;
  transition:
    transform var(--transition),
    border-color var(--transition);
  padding: 0;
}

.swatch:hover {
  transform: scale(1.08);
  z-index: 1;
}

.swatch--active {
  border-color: #fff;
  box-shadow: 0 0 0 1px var(--primary);
  transform: scale(1.08);
}

/* ─── Color trigger button (replaces "Eigene Farbe") ─── */
.color-trigger {
  width: min-content;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  margin-top: 4px;
  padding: 5px 12px 5px 5px;
  border-radius: 8px;
  border: 1px solid var(--border);
  background: var(--muted);
  cursor: pointer;
  transition:
    border-color 0.15s ease,
    box-shadow 0.15s ease;
}

.color-trigger:hover {
  border-color: var(--ring);
}

.color-trigger__swatch {
  width: 22px;
  height: 22px;
  border-radius: 5px;
  border: 1px solid rgba(255, 255, 255, 0.15);
  flex-shrink: 0;
}

.color-trigger__hex {
  font-size: 12px;
  font-weight: 600;
  font-family: var(--font-mono);
  color: var(--muted-foreground);
  text-transform: uppercase;
}
</style>

<!-- Non-scoped styles for portaled popover content (PopoverPortal teleports outside component DOM) -->
<style>
.popover-content {
  width: 280px;
  padding: 17px;
  color: var(--popover-foreground);
  background: var(--popover);
  border: 1px solid var(--border);
  border-radius: var(--radius-md, 12px);
  box-shadow: var(--shadow-lg);
  display: flex;
  flex-direction: column;
  gap: 12px;
  z-index: 1000;
  animation: popover-in 0.15s ease;
}

@keyframes popover-in {
  from {
    opacity: 0;
    transform: translateY(-4px) scale(0.97);
  }
  to {
    opacity: 1;
    transform: translateY(0) scale(1);
  }
}

/* Popover header: swatch + color info */
.popover-header {
  display: flex;
  align-items: center;
  gap: 10px;
}

.popover-header__swatch {
  width: 32px;
  height: 32px;
  border-radius: 6px;
  border: 1px solid rgba(255, 255, 255, 0.12);
  flex-shrink: 0;
}

.popover-header__info {
  display: flex;
  flex-direction: column;
  gap: 1px;
}

.popover-header__label {
  font-size: 14px;
  font-weight: 600;
  color: var(--foreground);
}

.popover-header__value {
  font-size: 11px;
  font-family: var(--font-mono);
  color: var(--muted-foreground);
  text-transform: uppercase;
}

/* ─── Color area ─── */
.color-area-root {
  /* No dimensions needed on root if area defines them, but we keep it block level just in case */
  display: block;
}

.color-area {
  width: 246px;
  height: 140px;
  border-radius: 8px;
  position: relative;
  /* fallback background in case the gradient slot prop is missing or invalid */
  background-color: var(--secondary);
  box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.1);
}

.color-area-thumb {
  width: 18px;
  height: 18px;
  border-radius: 50%;
  border: 2px solid #fff;
  box-shadow: 0 1px 4px rgba(0, 0, 0, 0.4);
  position: absolute;
  transform: translate(-50%, -50%);
}

/* ─── Slider sections ─── */
.slider-section {
  display: flex;
  flex-direction: column;
  gap: 5px;
}

.slider-label {
  font-size: 11px;
  font-weight: 600;
  color: var(--muted-foreground);
  letter-spacing: 0.02em;
}

/* Root is the interaction container — needs position + dimensions */
.color-slider-root {
  position: relative;
  display: flex;
  align-items: center;
  width: 100%;
  height: 20px;
}

.color-slider-root--alpha {
  /* Checkerboard pattern behind alpha gradient */
  /* background-image:
    linear-gradient(45deg, rgba(255,255,255,0.1) 25%, transparent 25%),
    linear-gradient(-45deg, rgba(255,255,255,0.1) 25%, transparent 25%),
    linear-gradient(45deg, transparent 75%, rgba(255,255,255,0.1) 75%),
    linear-gradient(-45deg, transparent 75%, rgba(255,255,255,0.1) 75%); */
  background-size: 8px 8px;
  background-position:
    0 0,
    0 4px,
    4px -4px,
    -4px 0px;
  border-radius: 7px;
}

.color-slider-track {
  flex-grow: 1;
  height: 14px;
  border-radius: 7px;
}

.color-slider-thumb {
  width: 18px;
  height: 18px;
  border-radius: 50%;
  border: 2px solid #fff;
  box-shadow: 0 1px 4px rgba(0, 0, 0, 0.4);
}

/* ─── Values section ─── */
.values-section {
  display: flex;
  flex-direction: column;
  gap: 5px;
}

.values-row {
  display: flex;
  gap: 6px;
}

.value-input {
  flex: 1;
  padding: 6px 8px;
  font-size: 11px;
  font-family: var(--font-mono);
  background: var(--secondary);
  border: 1px solid var(--border);
  border-radius: 6px;
  color: var(--foreground);
  outline: none;
  transition: border-color 0.15s ease;
  text-transform: uppercase;
  min-width: 0;
}

.value-input:focus {
  border-color: var(--primary);
}

.value-input--hex {
  flex: 1.6;
}

.value-chip {
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 6px 4px;
  font-size: 11px;
  font-family: var(--font-mono);
  background: var(--secondary);
  border: 1px solid var(--border);
  border-radius: 6px;
  color: var(--muted-foreground);
  min-width: 32px;
  flex: 0.7;
}
</style>
