import client from './client'
import type { ApiEnvelope, Page } from '@/types'

export interface PageAccessRecord {
  id?: string
  page_id: string
  profile: 'none' | 'read' | 'write'
  design: 'none' | 'read' | 'write'
  links: 'none' | 'read' | 'write'
  support: 'none' | 'read' | 'write'
  media: 'none' | 'read' | 'write'
  analytics: 'none' | 'read'
  can_change_slug: boolean
  /** Only on API tokens. */
  can_upload_images?: boolean
}

export type PageAccessPayload = Omit<PageAccessRecord, 'id' | 'can_upload_images'>

export function pageAccessPayload(access: PageAccessPayload): PageAccessPayload {
  return {
    page_id: access.page_id,
    profile: access.profile,
    design: access.design,
    links: access.links,
    support: access.support,
    analytics: access.analytics,
    media: access.media,
    can_change_slug: access.can_change_slug,
  }
}

export interface AccountRecord {
  id: string
  name: string
  email: string
  role: 'superadmin' | 'owner' | 'employee'
  account_owner_id: string | null
  account_version: number
  is_active: boolean
  global_legal_capabilities: { create: boolean; edit: boolean; delete: boolean }
  global_infrastructure_capabilities: { edit: boolean }
  global_instance_wide_legals_capabilities: { edit: boolean }
  global_theme_capabilities: { install: boolean; uninstall: boolean }
  authentication_methods: { totp: boolean; passkeys: number }
  page_access: PageAccessRecord[]
}

export interface GlobalPermissions {
  legal: { create: boolean; edit: boolean; delete: boolean }
  infrastructure?: { edit: boolean }
  instance_wide_legals?: { edit: boolean }
  themes?: { install: boolean; uninstall: boolean }
}

export interface AccountPermissionsPayload extends GlobalPermissions {
  account_version: number
  page_access: PageAccessPayload[]
}

export async function getAccounts(): Promise<AccountRecord[]> {
  const response = await client.get<ApiEnvelope<AccountRecord[]>>('/accounts')
  return response.data.data
}

export async function createAccount(data: Record<string, unknown>): Promise<AccountRecord> {
  const response = await client.post<ApiEnvelope<AccountRecord>>('/accounts', data)
  return response.data.data
}

export async function updateAccount(
  id: string,
  data: Record<string, unknown>,
): Promise<AccountRecord> {
  const response = await client.put<ApiEnvelope<AccountRecord>>(`/accounts/${id}`, data)
  return response.data.data
}

export async function updateAccountPermissions(
  id: string,
  data: AccountPermissionsPayload,
): Promise<AccountRecord> {
  const response = await client.put<ApiEnvelope<AccountRecord>>(`/accounts/${id}/permissions`, {
    account_version: data.account_version,
    legal: data.legal,
    ...(data.infrastructure ? { infrastructure: data.infrastructure } : {}),
    ...(data.instance_wide_legals ? { instance_wide_legals: data.instance_wide_legals } : {}),
    ...(data.themes ? { themes: data.themes } : {}),
    page_access: data.page_access.map(pageAccessPayload),
  })
  return response.data.data
}

export async function deleteAccount(id: string): Promise<void> {
  await client.delete(`/accounts/${id}`)
}

export async function updatePageAccess(
  accountId: string,
  pageId: string,
  access: PageAccessRecord,
): Promise<void> {
  await client.put(`/accounts/${accountId}/pages/${pageId}/access`, pageAccessPayload(access))
}

export async function resetTotp(accountId: string): Promise<void> {
  await client.delete(`/accounts/${accountId}/totp`)
}

export async function clearPasskeys(accountId: string): Promise<void> {
  await client.delete(`/accounts/${accountId}/passkeys`)
}

export interface AuditRecord {
  id: string
  event: string
  actor: Pick<AccountRecord, 'id' | 'name' | 'email'> | null
  target: Pick<AccountRecord, 'id' | 'name' | 'email'> | null
  metadata: Record<string, unknown> | null
  created_at: string
}

export async function getAudits(): Promise<AuditRecord[]> {
  const response = await client.get<ApiEnvelope<{ items: AuditRecord[] }>>('/audits')
  return response.data.data.items
}

export type { Page }
