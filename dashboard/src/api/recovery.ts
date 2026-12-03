import { Passkeys } from '@laravel/passkeys'
import client from './client'
import { csrf } from './auth'
import type { SecurityEnrollmentApi } from '@/composables/useSecurityEnrollment'
import type { SecurityState } from './security'
import type { ApiEnvelope } from '@/types'
export async function forgotPassword(email: string) {
  await csrf()
  await client.post('/auth/forgot-password', { email })
}
export async function resetPassword(
  email: string,
  token: string,
  password: string,
  password_confirmation: string,
) {
  await csrf()
  await client.post('/auth/reset-password', { email, token, password, password_confirmation })
}
export async function finishRecovery() {
  await client.post('/auth/recovery/finish')
}
const unavailable = async (): Promise<never> => {
  throw new Error('Operation unavailable in recovery setup.')
}
export const recoveryEnrollmentApi: SecurityEnrollmentApi = {
  getSecurity: async () =>
    (await client.get<ApiEnvelope<SecurityState>>('/auth/recovery/security')).data.data,
  beginTotp: async () => (await client.post('/auth/recovery/totp')).data.data,
  confirmTotp: async (code: string) =>
    (await client.post('/auth/recovery/totp/confirm', { code })).data.data.recovery_codes,
  registerPasskey: async (name: string) => {
    await Passkeys.register({
      name,
      routes: {
        options: '/api/v1/auth/recovery/passkeys/options',
        submit: '/api/v1/auth/recovery/passkeys',
      },
    })
  },
  regenerateRecoveryCodes: unavailable,
  disableTotp: unavailable,
  renamePasskey: unavailable,
  removePasskey: unavailable,
}
