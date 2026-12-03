import { computed, readonly, ref, watch } from 'vue'

export type AppearancePreference = 'system' | 'light' | 'dark'
export type ResolvedAppearance = 'light' | 'dark'

const APPEARANCE_STORAGE_KEY = 'madlink_dashboard_theme'
const preference = ref<AppearancePreference>('system')
const systemIsDark = ref(false)
const resolvedAppearance = computed<ResolvedAppearance>(() => {
  if (preference.value === 'system') {
    return systemIsDark.value ? 'dark' : 'light'
  }

  return preference.value
})

let initialized = false

function isAppearancePreference(value: string | null): value is AppearancePreference {
  return value === 'system' || value === 'light' || value === 'dark'
}

function readStoredPreference(): AppearancePreference {
  try {
    const storedPreference = localStorage.getItem(APPEARANCE_STORAGE_KEY)

    return isAppearancePreference(storedPreference) ? storedPreference : 'system'
  } catch {
    return 'system'
  }
}

function applyResolvedAppearance(): void {
  const isDark = resolvedAppearance.value === 'dark'

  document.documentElement.classList.toggle('dark', isDark)
  document.documentElement.dataset.appearance = preference.value
  document.documentElement.style.colorScheme = resolvedAppearance.value
}

export function initializeAppearance(): void {
  if (initialized) {
    return
  }

  initialized = true
  preference.value = readStoredPreference()

  const colorScheme = window.matchMedia('(prefers-color-scheme: dark)')
  systemIsDark.value = colorScheme.matches
  colorScheme.addEventListener('change', (event) => {
    systemIsDark.value = event.matches
  })
  window.addEventListener('storage', (event) => {
    if (event.key !== APPEARANCE_STORAGE_KEY) {
      return
    }

    preference.value = isAppearancePreference(event.newValue) ? event.newValue : 'system'
  })

  watch([preference, systemIsDark], applyResolvedAppearance, { immediate: true })
}

export function useAppearance() {
  function setAppearance(nextPreference: AppearancePreference): void {
    preference.value = nextPreference

    try {
      localStorage.setItem(APPEARANCE_STORAGE_KEY, nextPreference)
    } catch {
      // The selected appearance still applies for the current page lifecycle.
    }
  }

  return {
    preference: readonly(preference),
    resolvedAppearance,
    setAppearance,
  }
}
