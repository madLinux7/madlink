import client from './client'
import axios from 'axios'

export type AboutLanguage = 'de' | 'en'
export type LicenseCategory = 'libraries' | 'fonts' | 'icons_logo' | 'geoip'
export interface LicenseText {
  id: string
  origin: string
  url: string
}
export interface ThirdPartyNotice {
  id: string
  category: LicenseCategory
  name: string
  versions: readonly string[]
  origin: string
  spdx: string | null
  attribution: string
  license_text_ids: readonly string[]
  status: 'package_license' | 'upstream_license' | 'author_confirmed' | 'unresolved' | 'conditional'
  notes: string
}
export interface AboutInformation {
  application: { name: string; version: string; project_url: string; copyright: string }
  license: { spdx: string; license_text_id: string; explanation: string }
  source: { repository_url: string; notice: string }
  notices: readonly { id: string; text: string }[]
  third_party: readonly ThirdPartyNotice[]
  license_texts: readonly LicenseText[]
}
export async function fetchAboutInformation(
  language: AboutLanguage,
  signal?: AbortSignal,
): Promise<AboutInformation> {
  const response = await client.get<{ data: AboutInformation }>('/about-and-license', {
    params: { lang: language },
    signal,
  })
  return response.data.data
}

const licenseTextRequests = new Map<string, Promise<string>>()

export function fetchLicenseText(reference: LicenseText): Promise<string> {
  const cached = licenseTextRequests.get(reference.id)
  if (cached) return cached
  const request = axios
    .get<string>(reference.url, {
      responseType: 'text',
      headers: { Accept: 'text/plain' },
    })
    .then((response) => response.data)
    .catch((error: unknown) => {
      licenseTextRequests.delete(reference.id)
      throw error
    })
  licenseTextRequests.set(reference.id, request)
  return request
}
