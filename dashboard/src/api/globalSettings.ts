import client from './client'
import type { ApiEnvelope } from '@/types'
export type FeatureKey =
  'forgot_password_feature' | 'email_invites_feature' | 'central_legal_text_management' | 'strict_eu_compliance_mode' | 'mcp_server'
export type FeatureFlags = Record<FeatureKey, boolean>
export interface MediaLimits {
  max_image_dimension: number
  max_media_size: number
}
export interface GlobalSettings {
  limits: MediaLimits
  stored: FeatureFlags
  effective: FeatureFlags
  mail_available: boolean
  lock_reason: string | null
}
export async function getFeatures(): Promise<FeatureFlags> {
  return (await client.get<ApiEnvelope<FeatureFlags>>('/auth/features')).data.data
}
export async function getGlobalSettings(): Promise<GlobalSettings> {
  return (await client.get<ApiEnvelope<GlobalSettings>>('/settings/global')).data.data
}
export async function saveGlobalSettings(
  stored: FeatureFlags | { limits: MediaLimits },
): Promise<GlobalSettings> {
  return (await client.put<ApiEnvelope<GlobalSettings>>('/settings/global', stored)).data.data
}

export interface LegalManagementImpactPage {
  id: string
  name: string
  slug: string
}
export async function getLegalManagementImpact(): Promise<LegalManagementImpactPage[]> {
  return (
    await client.get<ApiEnvelope<{ pages: LegalManagementImpactPage[] }>>(
      '/settings/global/legal-management-impact',
    )
  ).data.data.pages
}
