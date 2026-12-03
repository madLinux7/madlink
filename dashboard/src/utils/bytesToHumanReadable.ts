import { i18n } from '@/i18n'

export const storageUnits = ['Bytes', 'KB', 'MB', 'GB', 'TB'] as const
export type StorageUnit = (typeof storageUnits)[number]

export const storageUnitBytes: Record<StorageUnit, number> = {
  Bytes: 1,
  KB: 1024,
  MB: 1024 ** 2,
  GB: 1024 ** 3,
  TB: 1024 ** 4,
}

export function bytesToHumanReadable(
  bytes: number,
  locale: string = i18n.global.locale.value,
): string {
  if (!Number.isFinite(bytes) || bytes < 0) return '—'

  let index = storageUnits.reduce(
    (current, unit, index) => (bytes >= storageUnitBytes[unit] ? index : current),
    0,
  )
  let unit = storageUnits[index]!
  let value = bytes / storageUnitBytes[unit]
  // Promote rounded boundary values rather than displaying 1024 KB beside 1 MB.
  if (Number(value.toFixed(2)) >= 1024 && index < storageUnits.length - 1) {
    index += 1
    unit = storageUnits[index]!
    value = bytes / storageUnitBytes[unit]
  }
  return `${new Intl.NumberFormat(locale, { maximumFractionDigits: 2 }).format(value)} ${unit === 'Bytes' ? 'B' : unit}`
}
