import type { MediaKind } from '@/api/media'

export interface MediaAccept {
  /** MIME types the media slot takes. */
  types: readonly string[]
  /** Those of `types` that are sent as crop source and can be cropped. */
  cropSource: readonly string[]
}

const raster = ['image/jpeg', 'image/png', 'image/webp'] as const
const svg = 'image/svg+xml'
// The server renders an SVG crop source to a raster image, so these slots store WebP.
const convertsSvg: MediaAccept = { types: [...raster, svg], cropSource: [...raster, svg] }

export const mediaAccept: Record<MediaKind, MediaAccept> = {
  'profile-image': convertsSvg,
  'og-image': convertsSvg,
  background: {
    types: [...raster, svg, 'image/gif', 'video/mp4', 'video/webm'],
    cropSource: raster,
  },
  'link-thumbnail': { types: [...raster, svg], cropSource: raster },
}

/** Whether a type read during a drag fits the slot; a type the browser does not reveal counts as fitting. */
export function acceptsDraggedType(kind: MediaKind, type: string): boolean {
  return type === '' || mediaAccept[kind].types.includes(type)
}
