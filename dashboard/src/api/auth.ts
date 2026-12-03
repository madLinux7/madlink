import client from './client'
import axios from 'axios'
import type { ApiEnvelope, User } from '@/types'

export interface LoginResult {
  requires_two_factor: boolean
  user?: User
}

async function csrf(): Promise<void> {
  await axios.get('/sanctum/csrf-cookie', {
    withCredentials: true,
    withXSRFToken: true,
  })
}

export async function login(email: string, password: string): Promise<LoginResult> {
  await csrf()
  const res = await client.post<ApiEnvelope<LoginResult>>('/auth/login', {
    email,
    password,
  })
  return res.data.data
}

export async function twoFactorChallenge(code: string): Promise<User> {
  const res = await client.post<ApiEnvelope<LoginResult>>('/auth/two-factor-challenge', { code })
  if (!res.data.data.user) throw new Error('Authenticated user missing from response.')
  return res.data.data.user
}

export async function logout(): Promise<void> {
  await client.post('/auth/logout')
}

export async function me(): Promise<User> {
  const res = await client.get<ApiEnvelope<User>>('/me')
  return res.data.data
}

export { csrf }
