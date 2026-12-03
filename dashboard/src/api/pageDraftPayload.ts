import type { DraftLink } from '@/types'

const PERSISTABLE_LINK_FIELDS = [
  'id',
  'client_key',
  'title',
  'url',
  'thumbnail_asset_key',
  'thumbnail_position',
  'thumbnail_type',
  'favicon_key',
  'favicon_position',
  'title_position',
  'hide_title',
  'is_top',
  'custom_css',
  'design_presets',
  'is_visible',
  'schedule_start',
  'schedule_end',
] as const satisfies readonly (keyof DraftLink)[]

type PersistableLinkField = (typeof PERSISTABLE_LINK_FIELDS)[number]
type PatchableLinkField = Exclude<PersistableLinkField, 'id' | 'client_key'>
export type PersistableDraftLink = Pick<DraftLink, PersistableLinkField>

export type PreviewLinkPatch = { id: string } & Partial<
  Omit<PersistableDraftLink, 'id' | 'client_key'>
>
export type PreviewLinkCreate = PersistableDraftLink & {
  client_key: string
  title: string
  url: string
}

export interface PreviewLinkDelta {
  base_revision: number
  patches?: PreviewLinkPatch[]
  creates?: PreviewLinkCreate[]
  deletes?: string[]
  order?: string[]
}

const PATCHABLE_LINK_FIELDS = PERSISTABLE_LINK_FIELDS.filter(
  (field): field is PatchableLinkField => field !== 'id' && field !== 'client_key',
)

function draftLinkKey(link: DraftLink): string | null {
  return link.id ?? link.client_key ?? null
}

export function serializeDraftLink(link: DraftLink): PersistableDraftLink {
  return Object.fromEntries(
    PERSISTABLE_LINK_FIELDS.map((field) => [field, link[field]]),
  ) as PersistableDraftLink
}

export function buildPreviewLinkDelta(
  baseline: DraftLink[],
  current: DraftLink[],
  baseRevision: number,
): PreviewLinkDelta | null {
  const baselineById = new Map(
    baseline
      .filter((link): link is DraftLink & { id: string } => Boolean(link.id))
      .map((link) => [link.id, link]),
  )
  const currentIds = new Set(current.flatMap((link) => (link.id ? [link.id] : [])))
  const patches = current.flatMap((link): PreviewLinkPatch[] => {
    if (!link.id) return []
    const original = baselineById.get(link.id)
    if (!original) return []

    const serializedOriginal = serializeDraftLink(original)
    const serializedCurrent = serializeDraftLink(link)
    const patch: Record<string, unknown> = { id: link.id }
    for (const field of PATCHABLE_LINK_FIELDS) {
      if (JSON.stringify(serializedOriginal[field]) !== JSON.stringify(serializedCurrent[field])) {
        patch[field] = serializedCurrent[field]
      }
    }

    return Object.keys(patch).length > 1 ? [patch as PreviewLinkPatch] : []
  })
  const creates = current.flatMap((link): PreviewLinkCreate[] => {
    if (link.id || !link.client_key) return []
    const { id: _id, ...serialized } = serializeDraftLink(link)

    return [{ ...serialized, client_key: link.client_key, title: link.title, url: link.url }]
  })
  const deletes = baseline.flatMap((link) => (link.id && !currentIds.has(link.id) ? [link.id] : []))
  const baselineOrder = baseline.flatMap((link) => {
    const key = draftLinkKey(link)
    return key ? [key] : []
  })
  const currentOrder = current.flatMap((link) => {
    const key = draftLinkKey(link)
    return key ? [key] : []
  })
  const implicitOrder = [
    ...baselineOrder.filter((key) => !deletes.includes(key)),
    ...creates.map((link) => link.client_key),
  ]
  const orderChanged = JSON.stringify(implicitOrder) !== JSON.stringify(currentOrder)

  if (patches.length === 0 && creates.length === 0 && deletes.length === 0 && !orderChanged)
    return null

  return {
    base_revision: baseRevision,
    ...(patches.length ? { patches } : {}),
    ...(creates.length ? { creates } : {}),
    ...(deletes.length ? { deletes } : {}),
    ...(orderChanged ? { order: currentOrder } : {}),
  }
}
