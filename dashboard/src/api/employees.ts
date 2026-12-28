import client from './client'
import type { ApiEnvelope } from '@/types'
import { pageAccessPayload, type PageAccessRecord } from './accounts'
export interface EmployeeRecord {
  id: string
  name: string
  email: string
  account_version: number
  is_active: boolean
  page_access: PageAccessRecord[]
}
export async function getEmployees(): Promise<EmployeeRecord[]> {
  return (await client.get<ApiEnvelope<EmployeeRecord[]>>('/employees')).data.data
}
export async function saveEmployeePermissions(
  id: string,
  account_version: number,
  page_access: PageAccessRecord[],
  is_active?: boolean,
): Promise<void> {
  await client.put(`/employees/${id}/permissions`, {
    account_version,
    page_access: page_access.map(pageAccessPayload),
    ...(is_active === undefined ? {} : { is_active }),
  })
}
export async function setEmployeeActive(id: string, is_active: boolean): Promise<void> {
  await client.put(`/employees/${id}`, { is_active })
}
export async function deleteEmployee(id: string): Promise<void> {
  await client.delete(`/employees/${id}`)
}
