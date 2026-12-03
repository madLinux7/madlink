import { isAxiosError } from 'axios'
import { i18n } from '@/i18n'
import { quotaKeys } from './quota'
import { bytesToHumanReadable } from '@/utils/bytesToHumanReadable'

export function quotaErrorMessage(error: unknown): string | null {
  if (!isAxiosError(error)) return null
  const quota = error.response?.data?.errors?.quota
  if (!quota || quota.code !== 'quota_exceeded' || !quotaKeys.includes(quota.quota)) return null
  const format = (value: number) =>
    quota.quota === 'storage_bytes' ? bytesToHumanReadable(value) : value
  return i18n.global.t('quota.exceeded', {
    quota: i18n.global.t(`quota.names.${quota.quota}`),
    usage: format(quota.usage),
    limit: format(quota.limit),
    increase: format(quota.requested_increase),
  })
}
