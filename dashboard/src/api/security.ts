import { Passkeys } from '@laravel/passkeys'
import client from './client'
import type { ApiEnvelope, User } from '@/types'

export interface PasskeyRecord {
  id: string
  name: string
  created_at: string
  last_used_at: string | null
}

export interface SecurityState {
  user: User
  passkeys: PasskeyRecord[]
}

export async function getSecurity(): Promise<SecurityState> {
  const response = await client.get<ApiEnvelope<SecurityState>>('/security')
  return response.data.data
}

export async function updateIdentity(name: string, email: string): Promise<User> {
  const response = await client.put<ApiEnvelope<User>>('/security/identity', { name, email })
  return response.data.data
}

export async function updatePassword(
  password: string,
  passwordConfirmation: string,
): Promise<void> {
  await client.put('/security/password', {
    password,
    password_confirmation: passwordConfirmation,
  })
}

export async function beginTotp(): Promise<{
  secret: string
  provisioning_uri: string
  qr_svg: string
}> {
  const response = await client.post('/security/totp')
  return response.data.data
}

export async function confirmTotp(code: string): Promise<string[]> {
  const response = await client.post('/security/totp/confirm', { code })
  return response.data.data.recovery_codes
}

export async function regenerateRecoveryCodes(): Promise<string[]> {
  const response = await client.post('/security/totp/recovery-codes')
  return response.data.data.recovery_codes
}

export async function disableTotp(): Promise<void> {
  await client.delete('/security/totp')
}

export async function registerPasskey(name: string): Promise<void> {
  await Passkeys.register({
    name,
    routes: {
      options: '/api/v1/security/passkeys/options',
      submit: '/api/v1/security/passkeys',
    },
  })
}

export async function renamePasskey(id: string, name: string): Promise<void> {
  await client.put(`/security/passkeys/${id}`, { name })
}

export async function removePasskey(id: string): Promise<void> {
  await client.delete(`/security/passkeys/${id}`)
}
