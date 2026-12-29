import client from './client'
import type { ApiEnvelope, Page, User } from '@/types'
import { pageAccessPayload, type GlobalPermissions, type PageAccessRecord } from './accounts'

export type TokenAbility =
  | 'legal_create'
  | 'legal_edit'
  | 'legal_delete'
  | 'infrastructure_edit'
  | 'instance_wide_legals_edit'
  | 'theme_install'
  | 'theme_uninstall'
  | 'create_pages'
  | 'delete_pages'
  | 'manage_employees'
  | 'manage_instance'

export interface TokenPermissions {
  mirrors_global_permissions: boolean
  abilities: TokenAbility[]
  mirrors_page_access: boolean
  page_access: PageAccessRecord[]
}

export interface ApiToken extends TokenPermissions {
  id: number
  name: string
  expires_at: string | null
  last_used_at: string | null
  created_at: string
}

export interface TokenPayload extends TokenPermissions {
  name: string
}

export interface TokenList {
  items: ApiToken[]
  /** Null while the MCP server is switched off. */
  mcp_url: string | null
}

export interface CreatedToken {
  token: ApiToken
  plain_text_token: string
}

function body(payload: TokenPayload): TokenPayload {
  return {
    ...payload,
    page_access: payload.page_access.map((access) => ({
      ...pageAccessPayload(access),
      can_upload_images: access.can_upload_images ?? false,
    })),
  }
}

export async function getTokens(): Promise<TokenList> {
  return (await client.get<ApiEnvelope<TokenList>>('/api-tokens')).data.data
}

export async function createToken(
  payload: TokenPayload,
  expires_at: string | null,
): Promise<CreatedToken> {
  const response = await client.post<ApiEnvelope<CreatedToken>>('/api-tokens', {
    ...body(payload),
    expires_at,
  })
  return response.data.data
}

export async function updateToken(id: number, payload: TokenPayload): Promise<ApiToken> {
  const response = await client.put<ApiEnvelope<ApiToken>>(`/api-tokens/${id}`, body(payload))
  return response.data.data
}

export async function revokeToken(id: number): Promise<void> {
  await client.delete(`/api-tokens/${id}`)
}

/** The rights the user holds, which are the most a token can get. */
export function ownGlobalPermissions(user: User): GlobalPermissions {
  return {
    legal: user.global_legal_capabilities,
    infrastructure: user.global_infrastructure_capabilities,
    instance_wide_legals: user.global_instance_wide_legals_capabilities,
    themes: user.global_theme_capabilities,
  }
}

export function ownPageAccess({ id, permissions }: Page): PageAccessRecord {
  const level = (area: { read: boolean; write: boolean }) =>
    area.write ? 'write' : area.read ? 'read' : 'none'
  return {
    page_id: id,
    profile: level(permissions.profile),
    design: level(permissions.design),
    links: level(permissions.links),
    support: level(permissions.support),
    media: level(permissions.media),
    analytics: permissions.analytics.read ? 'read' : 'none',
    can_change_slug: permissions.change_slug,
    can_upload_images: permissions.media.write,
  }
}

/** Takes out what the user no longer holds, because the API refuses to save it. */
export function withinOwnAccess(access: PageAccessRecord, own: PageAccessRecord): PageAccessRecord {
  const lower = <Level extends string>(wanted: Level, held: Level): Level =>
    wanted === 'none' || held === 'write' ? wanted : held
  return {
    page_id: access.page_id,
    profile: lower(access.profile, own.profile),
    design: lower(access.design, own.design),
    links: lower(access.links, own.links),
    support: lower(access.support, own.support),
    media: lower(access.media, own.media),
    analytics: own.analytics === 'read' ? access.analytics : 'none',
    can_change_slug: access.can_change_slug && own.can_change_slug,
    // Undefined hides the right in the form. Only pages the token created have it.
    can_upload_images: (access.can_upload_images && own.can_upload_images) || undefined,
  }
}

export function toGlobalPermissions(abilities: TokenAbility[]): GlobalPermissions {
  const has = (ability: TokenAbility) => abilities.includes(ability)
  return {
    legal: { create: has('legal_create'), edit: has('legal_edit'), delete: has('legal_delete') },
    infrastructure: { edit: has('infrastructure_edit') },
    instance_wide_legals: { edit: has('instance_wide_legals_edit') },
    themes: { install: has('theme_install'), uninstall: has('theme_uninstall') },
  }
}

export function toAbilities(permissions: GlobalPermissions): TokenAbility[] {
  const ticked: [TokenAbility, boolean | undefined][] = [
    ['legal_create', permissions.legal.create],
    ['legal_edit', permissions.legal.edit],
    ['legal_delete', permissions.legal.delete],
    ['infrastructure_edit', permissions.infrastructure?.edit],
    ['instance_wide_legals_edit', permissions.instance_wide_legals?.edit],
    ['theme_install', permissions.themes?.install],
    ['theme_uninstall', permissions.themes?.uninstall],
  ]
  return ticked.flatMap(([ability, isTicked]) => (isTicked ? [ability] : []))
}
