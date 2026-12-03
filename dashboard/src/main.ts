import { createApp } from 'vue'
import { createPinia } from 'pinia'
import { i18n } from './i18n'
import router from './router'
import { useAuthStore } from './stores/auth'
import { autoAnimatePlugin } from '@formkit/auto-animate/vue'
import App from './App.vue'
import './style.css'
import { initializeAppearance } from '@/composables/useAppearance'

initializeAppearance()
const app = createApp(App)
app.provide('weight', 'bold')
const pinia = createPinia()

app.use(pinia)
app.use(i18n)
app.use(autoAnimatePlugin)

async function bootstrap(): Promise<void> {
  const auth = useAuthStore(pinia)

  await auth.initialize()
  app.use(router)
  await router.isReady()
  app.mount('#app')
}

void bootstrap()
