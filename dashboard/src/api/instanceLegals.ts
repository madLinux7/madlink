import client from './client'
import type { ApiEnvelope, InstanceLegalType, Legal } from '@/types'

/** Public addresses of the instance-wide legal texts; null when the type has none. */
export async function getInstanceLegalUrls(): Promise<Record<InstanceLegalType, string | null>> {
  const res =
    await client.get<ApiEnvelope<Record<InstanceLegalType, string | null>>>('/instance-legals')
  return res.data.data
}

/** Returns every legal of the type with its updated flag and permissions. */
export async function assignInstanceLegal(
  type: InstanceLegalType,
  legalId: string | null,
): Promise<Legal[]> {
  const res = await client.put<ApiEnvelope<Legal[]>>(`/instance-legals/${type}`, {
    legal_id: legalId,
  })
  return res.data.data
}
