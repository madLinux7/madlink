<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import { PhPencil } from '@phosphor-icons/vue'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { PopoverRoot, PopoverTrigger, PopoverContent, PopoverPortal } from 'reka-ui'
import { usePageDraftStore } from '@/stores/pageDraft'
import { useThemeStore } from '@/stores/theme'
import { Waves } from '@lucide/vue'
import { validateCssGradientString } from '@/utils/gradientCheck'

const { t } = useI18n()
const pageStore = usePageDraftStore()
const themeStore = useThemeStore()

const CUSTOM_VALUE = 'custom'
const FALLBACK_CUSTOM_GRADIENT = 'linear-gradient(to right, #414345, #232526)'

const activeGradient = computed(() => pageStore.page?.theme_config?.gradient ?? 'brand-default')

const storedCustomGradient = computed(
  () => pageStore.page?.theme_config?.custom_gradient ?? FALLBACK_CUSTOM_GRADIENT,
)

function selectGradient(value: string) {
  const config = { ...(pageStore.page?.theme_config ?? {}), gradient: value }
  pageStore.patchPage({ theme_config: config }, 'immediate')
}

// ── Custom gradient popover state ───────────────────────────────────────────

const popoverOpen = ref(false)
const draftGradient = ref('')

const previewCustomGradient = ref(storedCustomGradient.value)

watch(popoverOpen, (isOpen) => {
  if (isOpen) {
    draftGradient.value = storedCustomGradient.value
  }
})

const isValidGradient = computed(() => isGradientString(draftGradient.value))

function isGradientString(value: string): boolean {
  if (!validateCssGradientString(value)) return false
  else {
    previewCustomGradient.value = draftGradient.value
    return true
  }
}

function saveCustomGradient() {
  if (!isValidGradient.value) {
    return
  }

  pageStore.patchPage(
    {
      theme_config: {
        gradient: CUSTOM_VALUE,
        custom_gradient: draftGradient.value.trim(),
      },
    },
    'immediate',
  )

  popoverOpen.value = false
}

function onOpenChange(open: boolean) {
  if (!open && !isValidGradient.value) {
    draftGradient.value = storedCustomGradient.value
  }
  popoverOpen.value = open
}
</script>

<template>
  <BorderHeadingCard
    :icon="Waves"
    :title="t('theme.gradient')"
    :description="t('theme.gradient_desc')"
  >
    <div class="gradient-grid">
      <button
        v-for="preset in themeStore.gradients"
        :key="preset.value"
        class="gradient-swatch"
        :class="{ 'gradient-swatch--active': activeGradient === preset.value }"
        :title="preset.name"
        :style="{ background: preset.css }"
        @click="selectGradient(preset.value)"
      />

      <PopoverRoot
        :open="popoverOpen"
        @update:open="onOpenChange"
      >
        <PopoverTrigger as-child>
          <button
            class="gradient-swatch gradient-swatch--custom"
            :class="{ 'gradient-swatch--active': activeGradient === CUSTOM_VALUE }"
            :title="t('theme.custom_gradient')"
            :style="{ background: previewCustomGradient }"
          >
            <PhPencil :size="20" />
          </button>
        </PopoverTrigger>

        <PopoverPortal>
          <PopoverContent
            class="gradient-popover-content"
            :side-offset="8"
            side="bottom"
          >
            <div class="gradient-popover-title">{{ t('theme.custom_gradient') }}</div>
            <textarea
              v-model="draftGradient"
              class="gradient-textarea"
              rows="3"
              :placeholder="t('theme.custom_gradient_placeholder')"
            />
            <div class="gradient-popover-footer">
              <span
                class="gradient-validation"
                :class="{ 'gradient-validation--valid': isValidGradient }"
              >
                {{ isValidGradient ? 'OK' : t('theme.custom_gradient_invalid') }}
              </span>
              <button
                class="btn btn-primary"
                :disabled="!isValidGradient"
                @click="saveCustomGradient"
              >
                {{ t('common.save') }}
              </button>
            </div>
          </PopoverContent>
        </PopoverPortal>
      </PopoverRoot>
    </div>
  </BorderHeadingCard>
</template>

<style scoped>
.gradient-grid {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

.gradient-swatch {
  width: 44px;
  height: 44px;
  border-radius: 100%;
  cursor: pointer;
  transition:
    box-shadow var(--transition),
    transform var(--transition);
  outline: none;
  border: none;
  padding: 0;
}

.gradient-swatch:hover {
  transform: scale(1.1);
}

.gradient-swatch--active {
  box-shadow: 0 0 0 2px var(--primary);
}

.gradient-swatch--custom {
  display: flex;
  align-items: center;
  justify-content: center;
  position: relative;
}

.gradient-swatch--custom::before {
  content: '';
  position: absolute;
  inset: 0;
  border-radius: 100%;
  background: rgba(0, 0, 0, 0.25);
  opacity: 0;
  transition: opacity var(--transition);
}

.gradient-swatch--custom:hover::before {
  opacity: 1;
}

.custom-icon {
  position: relative;
  width: 18px;
  height: 18px;
  color: #fff;
  filter: drop-shadow(0 1px 2px rgba(0, 0, 0, 0.35));
}
</style>

<!-- Non-scoped styles for portaled popover content -->
<style>
.gradient-popover-content {
  width: 320px;
  padding: 16px;
  color: var(--popover-foreground);
  background: var(--popover);
  border: 1px solid var(--border);
  border-radius: var(--radius-md, 12px);
  box-shadow: var(--shadow-lg);
  display: flex;
  flex-direction: column;
  gap: 12px;
  z-index: 1000;
  animation: gradient-popover-in 0.15s ease;
}

@keyframes gradient-popover-in {
  from {
    opacity: 0;
    transform: translateY(-4px) scale(0.97);
  }
  to {
    opacity: 1;
    transform: translateY(0) scale(1);
  }
}

.gradient-popover-title {
  font-size: 14px;
  font-weight: 600;
  color: var(--foreground);
}

.gradient-textarea {
  width: 100%;
  min-height: 80px;
  padding: 10px 12px;
  font-size: 13px;
  font-family: var(--font-mono);
  line-height: 1.4;
  background: var(--secondary);
  border: 1px solid var(--border);
  border-radius: var(--radius-sm, 8px);
  color: var(--foreground);
  resize: vertical;
  outline: none;
  box-sizing: border-box;
}

.gradient-textarea:focus {
  border-color: var(--primary);
}

.gradient-popover-footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.gradient-validation {
  font-size: 12px;
  color: var(--destructive);
}

.gradient-validation--valid {
  color: var(--success);
}
</style>
