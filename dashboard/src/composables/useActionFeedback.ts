import { ref } from 'vue'
import { isAxiosError } from 'axios'
import { useI18n } from 'vue-i18n'
import { quotaErrorMessage } from '@/api/quotaError'

export function useActionFeedback() {
  const { t } = useI18n()
  const busy = ref(false)
  const successMessage = ref('')
  const errorMessage = ref('')
  const successToastOpen = ref(false)
  const errorToastOpen = ref(false)
  async function run(action: () => Promise<void>, success: string): Promise<boolean> {
    if (busy.value) return false
    busy.value = true
    successToastOpen.value = false
    errorToastOpen.value = false
    try {
      await action()
      successMessage.value = success
      successToastOpen.value = success.length > 0
      return true
    } catch (caught: unknown) {
      const emailErrors: unknown = isAxiosError(caught)
        ? caught.response?.data?.errors?.email
        : null
      const emailError = Array.isArray(emailErrors) ? emailErrors[0] : null
      const emailMessage =
        emailError === 'The email has already been taken.' ||
        emailError === 'This email address is already registered.'
          ? t('invitations.email_registered')
          : emailError === 'This email address already has a pending invitation.'
            ? t('invitations.email_invited')
            : emailError === 'This email address is already registered or invited.'
              ? t('invitations.email_unavailable')
              : null
      const raw =
        (caught as { response?: { data?: { message?: string } } }).response?.data?.message ??
        (caught instanceof Error ? caught.message : '')
      errorMessage.value =
        emailMessage ??
        (raw === 'The passkey operation was cancelled.' ||
        (caught instanceof DOMException && caught.name === 'NotAllowedError')
          ? t('security.passkey_operation_cancelled')
          : raw === 'The provided authentication code is invalid.'
            ? t('security.invalid_authentication_code')
            : (quotaErrorMessage(caught) ?? t('invitations.action_failed')))
      errorToastOpen.value = true
      return false
    } finally {
      busy.value = false
    }
  }
  return { busy, successMessage, errorMessage, successToastOpen, errorToastOpen, run }
}
