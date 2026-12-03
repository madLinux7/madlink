import type { PagePreviewDevice, PagePreviewDeviceCategory, PagePreviewDeviceId } from '@/types'

export const DEFAULT_PAGE_PREVIEW_DEVICE_ID: PagePreviewDeviceId = 'iphone-se'

export const PAGE_PREVIEW_DEVICE_CATEGORIES: readonly PagePreviewDeviceCategory[] = [
  'phone',
  'tablet',
  'foldable',
  'smart_display',
]

export const PAGE_PREVIEW_DEVICES: readonly PagePreviewDevice[] = [
  { id: 'iphone-se', name: 'iPhone SE', category: 'phone', width: 375, height: 667 },
  { id: 'iphone-xr', name: 'iPhone XR', category: 'phone', width: 414, height: 896 },
  { id: 'iphone-12-pro', name: 'iPhone 12 Pro', category: 'phone', width: 390, height: 844 },
  {
    id: 'iphone-14-pro-max',
    name: 'iPhone 14 Pro Max',
    category: 'phone',
    width: 430,
    height: 932,
  },
  { id: 'pixel-7', name: 'Pixel 7', category: 'phone', width: 412, height: 915 },
  {
    id: 'samsung-galaxy-s8-plus',
    name: 'Samsung Galaxy S8+',
    category: 'phone',
    width: 360,
    height: 740,
  },
  {
    id: 'samsung-galaxy-s20-ultra',
    name: 'Samsung Galaxy S20 Ultra',
    category: 'phone',
    width: 412,
    height: 915,
  },
  {
    id: 'samsung-galaxy-a51-71',
    name: 'Samsung Galaxy A51/71',
    category: 'phone',
    width: 412,
    height: 914,
  },
  { id: 'ipad-mini', name: 'iPad Mini', category: 'tablet', width: 768, height: 1024 },
  { id: 'ipad-air', name: 'iPad Air', category: 'tablet', width: 820, height: 1180 },
  { id: 'ipad-pro', name: 'iPad Pro', category: 'tablet', width: 1024, height: 1366 },
  {
    id: 'surface-pro-7',
    name: 'Surface Pro 7',
    category: 'tablet',
    width: 912,
    height: 1368,
  },
  {
    id: 'surface-duo',
    name: 'Surface Duo',
    category: 'foldable',
    width: 540,
    height: 720,
  },
  {
    id: 'galaxy-z-fold-5',
    name: 'Galaxy Z Fold 5',
    category: 'foldable',
    width: 344,
    height: 882,
  },
  {
    id: 'asus-zenbook-fold',
    name: 'Asus Zenbook Fold',
    category: 'foldable',
    width: 853,
    height: 1280,
  },
  {
    id: 'nest-hub',
    name: 'Nest Hub',
    category: 'smart_display',
    width: 1024,
    height: 600,
  },
  {
    id: 'nest-hub-max',
    name: 'Nest Hub Max',
    category: 'smart_display',
    width: 1280,
    height: 800,
  },
]

export function isPagePreviewDeviceId(value: string | null): value is PagePreviewDeviceId {
  return PAGE_PREVIEW_DEVICES.some((device) => device.id === value)
}

export function getPagePreviewDevice(id: PagePreviewDeviceId): PagePreviewDevice {
  return (
    PAGE_PREVIEW_DEVICES.find((device) => device.id === id) ??
    PAGE_PREVIEW_DEVICES.find((device) => device.id === DEFAULT_PAGE_PREVIEW_DEVICE_ID)!
  )
}
