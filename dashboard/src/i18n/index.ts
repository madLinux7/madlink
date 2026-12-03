import { createI18n } from 'vue-i18n'
import en from './en'
import de from './de'

const browserLocale = navigator.language.slice(0, 2)
const supportedLocales = ['en', 'de']
const locale = supportedLocales.includes(browserLocale) ? browserLocale : 'en'

export const i18n = createI18n({
  legacy: false,
  locale,
  fallbackLocale: 'en',
  messages: { en, de },
})
