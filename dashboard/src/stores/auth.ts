import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import { Passkeys } from '@laravel/passkeys'
import * as authApi from '@/api/auth'
import * as setupApi from '@/api/setup'
import type { User } from '@/types'

export const useAuthStore = defineStore('auth', () => {
  const user = ref<User | null>(null)
  const initialized = ref(false)
  const loading = ref(false)
  const error = ref<string | null>(null)
  const needsSetup = ref<boolean | null>(null)
  const authenticated = computed(() => user.value !== null)

  async function login(email: string, password: string): Promise<boolean> {
    loading.value = true
    error.value = null
    try {
      const data = await authApi.login(email, password)
      if (data.user) user.value = data.user
      return data.requires_two_factor
    } catch (err: unknown) {
      const e = err as { response?: { data?: { message?: string } } }
      error.value = e.response?.data?.message ?? 'Invalid credentials.'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function completeTwoFactor(code: string): Promise<void> {
    loading.value = true
    error.value = null
    try {
      user.value = await authApi.twoFactorChallenge(code)
    } catch (err: unknown) {
      const e = err as { response?: { data?: { message?: string } } }
      error.value = e.response?.data?.message ?? 'The authentication code is invalid.'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function loginWithPasskey(): Promise<void> {
    await authApi.csrf()
    await Passkeys.verify({
      routes: {
        options: '/api/v1/auth/passkeys/options',
        submit: '/api/v1/auth/passkeys',
      },
    })
    user.value = await authApi.me()
  }

  async function logout(): Promise<void> {
    try {
      await authApi.logout()
    } finally {
      user.value = null
    }
  }

  async function initialize(): Promise<void> {
    try {
      user.value = await authApi.me()
    } catch {
      user.value = null
    } finally {
      initialized.value = true
    }
  }

  async function checkSetup(): Promise<void> {
    if (needsSetup.value !== null) return
    try {
      const data = await setupApi.status()
      needsSetup.value = data.needs_setup
    } catch {
      needsSetup.value = false
    }
  }

  function setUser(newUser: User): void {
    user.value = newUser
  }

  return {
    user,
    initialized,
    authenticated,
    loading,
    error,
    needsSetup,
    login,
    completeTwoFactor,
    loginWithPasskey,
    logout,
    initialize,
    checkSetup,
    setUser,
  }
})
