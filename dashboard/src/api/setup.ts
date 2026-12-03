import client from './client'
import { csrf } from './auth'
import type { ApiEnvelope, User } from '@/types'

export async function status(): Promise<{ needs_setup: boolean }> {
  const res = await client.get<ApiEnvelope<{ needs_setup: boolean }>>('/setup/status')
  return res.data.data
}

export async function complete(
  name: string,
  email: string,
  password: string,
  password_confirmation: string,
): Promise<{ user: User }> {
  await csrf()
  const res = await client.post<ApiEnvelope<{ user: User }>>('/setup/complete', {
    name,
    email,
    password,
    password_confirmation,
  })
  return res.data.data
}
