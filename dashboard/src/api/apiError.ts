import { isAxiosError } from 'axios'
import { i18n } from '@/i18n'
import { bytesToHumanReadable } from '@/utils/bytesToHumanReadable'

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value)
}

export function apiErrorMessage(error: unknown): string | null {
  if (!isAxiosError(error)) return null
  const errors: unknown = error.response?.data?.errors
  if (!isRecord(errors)) return null
  const messages = Object.values(errors).flatMap((detail) => {
    if (!isRecord(detail)) return []
    const params = isRecord(detail.params) ? detail.params : {}
    switch (detail.code) {
      case 'media_transport_limit':
        return typeof params.max_bytes === 'number'
          ? [
              i18n.global.t('api_errors.media_transport_limit', {
                maximum: bytesToHumanReadable(params.max_bytes),
              }),
            ]
          : []
      case 'invalid_image_dimension':
        return typeof params.min === 'number' && typeof params.max === 'number'
          ? [
              i18n.global.t('api_errors.invalid_image_dimension', {
                min: params.min,
                max: params.max,
              }),
            ]
          : []
      case 'invalid_media_size':
        return [i18n.global.t('api_errors.invalid_media_size')]
      case 'image_too_large':
        return typeof params.max_megapixels === 'number'
          ? [i18n.global.t('api_errors.image_too_large', { maximum: params.max_megapixels })]
          : []
      case 'media_too_large':
        return typeof params.max_bytes === 'number'
          ? [
              i18n.global.t('api_errors.media_too_large', {
                maximum: bytesToHumanReadable(params.max_bytes),
              }),
            ]
          : []
      case 'profile_image_dimensions':
        return typeof params.width === 'number' &&
          typeof params.height === 'number' &&
          typeof params.min === 'number'
          ? [
              i18n.global.t('api_errors.profile_image_dimensions', {
                width: params.width,
                height: params.height,
                min: params.min,
              }),
            ]
          : []
      case 'unsuitable_library_file':
        return [i18n.global.t('api_errors.unsuitable_library_file')]
      case 'invalid_media_upload':
        return [i18n.global.t('api_errors.invalid_media_upload')]
      case 'invalid_settings':
        return [i18n.global.t('api_errors.invalid_settings')]
      default:
        return []
    }
  })
  return messages.length ? [...new Set(messages)].join(' ') : null
}
