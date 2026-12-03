// Applies the stored dashboard appearance before the first render to avoid a light/dark flash.
;(() => {
  let appearance = 'system'

  try {
    const storedAppearance = localStorage.getItem('madlink_dashboard_theme')
    appearance = ['system', 'light', 'dark'].includes(storedAppearance)
      ? storedAppearance
      : 'system'
  } catch {
    appearance = 'system'
  }

  const isDark =
    appearance === 'dark' ||
    (appearance === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches)

  document.documentElement.classList.toggle('dark', isDark)
  document.documentElement.dataset.appearance = appearance
  document.documentElement.style.colorScheme = isDark ? 'dark' : 'light'
})()
