import client from './client'
import { csrf } from './auth'
import type { ApiEnvelope, User } from '@/types'
import type { PageAccessRecord } from './accounts'

export interface Invitation {
  id: string
  email: string
  role: 'owner' | 'employee'
  account_owner_id: string | null
  locale: 'de' | 'en'
  page_access: PageAccessRecord[]
  status: 'pending' | 'expired' | 'revoked' | 'accepted'
  expires_at: string
}
export interface InvitationPayload {
  email: string
  role: 'owner' | 'employee'
  account_owner_id?: string
  locale: 'de' | 'en'
  page_access: PageAccessRecord[]
}
export async function listInvitations(): Promise<Invitation[]> {
  return (await client.get<ApiEnvelope<Invitation[]>>('/invitations')).data.data
}
export async function createInvitation(payload: InvitationPayload): Promise<void> {
  await client.post('/invitations', payload)
}
export async function resendInvitation(id: string): Promise<void> {
  await client.post(`/invitations/${id}/resend`)
}
export async function revokeInvitation(id: string): Promise<void> {
  await client.delete(`/invitations/${id}`)
}
export async function inspectInvitation(token: string): Promise<Invitation> {
  await csrf()
  return (await client.post<ApiEnvelope<Invitation>>('/invitations/inspect', { token })).data.data
}
export async function acceptInvitation(
  token: string,
  name: string,
  password: string,
  confirmation: string,
): Promise<User> {
  await csrf()
  const response = await client.post<ApiEnvelope<{ user: User }>>('/invitations/accept', {
    token,
    name,
    password,
    password_confirmation: confirmation,
  })
  await csrf()
  return response.data.data.user
}
