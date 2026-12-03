import client from './client'
import type { ApiEnvelope } from '@/types'

export const quotaKeys = ['pages', 'links', 'storage_bytes', 'employees'] as const
export type QuotaKey = (typeof quotaKeys)[number]
export type QuotaMode = 'inherit' | 'custom' | 'unlimited'
export interface QuotaState {
  mode: QuotaMode
  source: 'server' | 'account' | 'superadmin'
  limit: number | null
  default_limit: number
  usage: number | null
  remaining: number | null
  usage_available: boolean
  permanent?: number
  reserved?: number
}
export interface AccountQuota {
  account_id: string
  quotas: Record<QuotaKey, QuotaState>
  employee_reservations_available: boolean
}
export type LimitOverrides = Partial<Record<QuotaKey, { mode: QuotaMode; value?: number }>>

export async function getAccountQuota(accountId?: string): Promise<AccountQuota> {
  const response = await client.get<ApiEnvelope<AccountQuota>>(
    accountId ? `/accounts/${accountId}/limits` : '/account/quota',
  )
  return response.data.data
}
export async function updateLimits(
  accountId: string,
  limits: LimitOverrides,
): Promise<AccountQuota> {
  const response = await client.put<ApiEnvelope<AccountQuota>>(`/accounts/${accountId}/limits`, {
    limits,
  })
  return response.data.data
}
