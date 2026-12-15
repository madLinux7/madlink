import type { MediaKind } from '@/api/media'

export interface MediaAccept {
  /** MIME types the media slot takes. */
  types: readonly string[]
  /** Those of `types` that are sent as crop source and can be cropped. */
  cropSource: readonly string[]
}

const raster = ['image/jpeg', 'image/png', 'image/webp'] as const
const rasterOnly: MediaAccept = { types: raster, cropSource: raster }

export const mediaAccept: Record<MediaKind, MediaAccept> = {
  'profile-image': rasterOnly,
  'og-image': rasterOnly,
  background: { types: [...raster, 'image/gif', 'video/mp4', 'video/webm'], cropSource: raster },
  'link-thumbnail': rasterOnly,
}

/** Whether a type read during a drag fits the slot; a type the browser does not reveal counts as fitting. */
export function acceptsDraggedType(kind: MediaKind, type: string): boolean {
  return type === '' || mediaAccept[kind].types.includes(type)
}
