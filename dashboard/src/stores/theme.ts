import { defineStore } from 'pinia'
import { ref } from 'vue'
import * as themeApi from '@/api/theme'
import type { GradientPreset, ThemePreset } from '@/types'

export const useThemeStore = defineStore('theme', () => {
  const themes = ref<ThemePreset[]>([])
  const gradients = ref<GradientPreset[]>([])
  const loaded = ref(false)
  let requestId = 0

  async function fetch(force = false): Promise<void> {
    if (loaded.value && !force) return
    const currentRequest = ++requestId
    const [themesData, gradientsData] = await Promise.all([
      themeApi.getThemes(),
      themeApi.getGradients(),
    ])
    if (currentRequest !== requestId) return
    themes.value = themesData
    gradients.value = gradientsData
    loaded.value = true
  }

  return { themes, gradients, loaded, fetch }
})
