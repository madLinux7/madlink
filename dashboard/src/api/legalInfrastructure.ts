import client from './client'
import type { ApiEnvelope } from '@/types'

export const infrastructureCategories = [
  'hosting',
  'database',
  'storage',
  'backups',
  'mail',
  'proxy',
  'monitoring',
] as const
export type InfrastructureCategory = (typeof infrastructureCategories)[number]
export type InfrastructureStatus = 'not_used' | 'configured'
export interface InfrastructureService {
  provider: string | null
  address: string | null
  countries: string[] | null
  purpose: string | null
  data_categories: string[] | null
  recipient_role: string | null
  retention: string | null
  third_country_status: 'unknown' | 'yes' | 'no' | null
  target_country: string | null
  transfer_mechanism: string | null
  evidence_notes: string | null
}
export type InfrastructureConfig = Record<
  InfrastructureCategory,
  { status: InfrastructureStatus; services: InfrastructureService[] }
>
export interface InfrastructureState {
  enabled: boolean
  revision: number
  categories: InfrastructureConfig
  updated_at: string | null
  capabilities: { edit: boolean }
}
export function emptyInfrastructureService(): InfrastructureService {
  return {
    provider: null,
    address: null,
    countries: null,
    purpose: null,
    data_categories: null,
    recipient_role: null,
    retention: null,
    third_country_status: 'unknown',
    target_country: null,
    transfer_mechanism: null,
    evidence_notes: null,
  }
}
export function emptyInfrastructureConfig(): InfrastructureConfig {
  return {
    hosting: { status: 'not_used', services: [] },
    database: { status: 'not_used', services: [] },
    storage: { status: 'not_used', services: [] },
    backups: { status: 'not_used', services: [] },
    mail: { status: 'not_used', services: [] },
    proxy: { status: 'not_used', services: [] },
    monitoring: { status: 'not_used', services: [] },
  }
}
export async function getInfrastructure(): Promise<InfrastructureState> {
  return (await client.get<ApiEnvelope<InfrastructureState>>('/legal-infrastructure')).data.data
}
export async function saveInfrastructure(
  state: InfrastructureState,
  config: InfrastructureConfig,
): Promise<InfrastructureState> {
  return (
    await client.put<ApiEnvelope<InfrastructureState>>('/legal-infrastructure', {
      revision: state.revision,
      categories: config,
    })
  ).data.data
}
