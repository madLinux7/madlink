import { computed, onMounted, ref } from 'vue'
import { Passkeys } from '@laravel/passkeys'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import * as securityApi from '@/api/security'
import type { PasskeyRecord } from '@/api/security'
import { formatLocalDateTime } from '@/utils/formatDateTime'
import { useActionFeedback } from '@/composables/useActionFeedback'

export type SecurityEnrollmentApi = Pick<
  typeof securityApi,
  | 'getSecurity'
  | 'beginTotp'
  | 'confirmTotp'
  | 'regenerateRecoveryCodes'
  | 'disableTotp'
  | 'registerPasskey'
  | 'renamePasskey'
  | 'removePasskey'
>

export function useSecurityEnrollment(
  api: SecurityEnrollmentApi = securityApi,
  restricted = false,
) {
  const auth = useAuthStore()
  const { t } = useI18n()
  const { busy, successMessage, errorMessage, successToastOpen, errorToastOpen, run } =
    useActionFeedback()
  const totpEnabled = ref(false)
  const totpEnrollment = ref<Awaited<ReturnType<typeof securityApi.beginTotp>> | null>(null)
  const totpCode = ref('')
  const recoveryCodes = ref<string[]>([])
  const passkeyName = ref('')
  const passkeys = ref<PasskeyRecord[]>([])
  const passkeysSupported = Passkeys.isSupported()
  const editingPasskeyId = ref<string | null>(null)
  const editingPasskeyName = ref('')
  const addPasskeyDialogOpen = ref(false)
  const removePasskeyDialogOpen = ref(false)
  const passkeyToRemove = ref<PasskeyRecord | null>(null)
  const totpConfirmationAction = ref<'regenerate' | 'disable' | null>(null)

  const canAddPasskey = computed(() => passkeyName.value.trim().length > 2)
  const totpConfirmationTitle = computed(() =>
    totpConfirmationAction.value === 'regenerate'
      ? t('security.regenerate_recovery_codes_confirmation_title')
      : t('security.disable_authenticator_confirmation_title'),
  )
  const totpConfirmationDescription = computed(() =>
    totpConfirmationAction.value === 'regenerate'
      ? t('security.regenerate_recovery_codes_confirmation_description')
      : t('security.disable_authenticator_confirmation_description'),
  )
  const totpConfirmationButton = computed(() =>
    totpConfirmationAction.value === 'regenerate'
      ? t('security.regenerate_recovery_codes')
      : t('security.disable_authenticator'),
  )

  function formatLastUsed(value: string | null): string {
    if (value === null) return t('security.never')

    return formatLocalDateTime(value)
  }

  async function load() {
    const state = await api.getSecurity()
    if (!restricted) auth.setUser(state.user)
    totpEnabled.value = state.user.authentication_methods.totp
    passkeys.value = state.passkeys
  }
  async function beginTotp() {
    await run(async () => {
      totpEnrollment.value = await api.beginTotp()
    }, t('security.totp_started'))
  }

  async function confirmTotp() {
    await run(async () => {
      recoveryCodes.value = await api.confirmTotp(totpCode.value)
      totpEnrollment.value = null
      totpCode.value = ''
      await load()
    }, t('security.totp_enabled'))
  }

  async function regenerateCodes() {
    await run(async () => {
      recoveryCodes.value = await api.regenerateRecoveryCodes()
    }, t('security.recovery_codes_regenerated'))
  }

  async function copyRecoveryCodes() {
    await run(async () => {
      await navigator.clipboard.writeText(recoveryCodes.value.join('\n'))
    }, t('security.recovery_codes_copied'))
  }

  async function disableTotp() {
    await run(async () => {
      await api.disableTotp()
      recoveryCodes.value = []
      await load()
    }, t('security.authenticator_disabled'))
  }

  function requestRegenerateCodes() {
    totpConfirmationAction.value = 'regenerate'
  }

  function requestDisableTotp() {
    totpConfirmationAction.value = 'disable'
  }

  async function confirmTotpAction() {
    const action = totpConfirmationAction.value
    if (!action) return

    if (action === 'regenerate') {
      await regenerateCodes()
    } else {
      await disableTotp()
    }

    totpConfirmationAction.value = null
  }

  async function addPasskey() {
    await run(async () => {
      await api.registerPasskey(passkeyName.value)
      passkeyName.value = ''
      addPasskeyDialogOpen.value = false
      await load()
    }, t('security.passkey_added'))
  }

  function startRenamePasskey(passkey: PasskeyRecord) {
    editingPasskeyId.value = passkey.id
    editingPasskeyName.value = passkey.name
  }

  function cancelRenamePasskey() {
    editingPasskeyId.value = null
    editingPasskeyName.value = ''
  }

  function updateEditingPasskeyName(event: Event) {
    if (event.target instanceof HTMLInputElement) {
      editingPasskeyName.value = event.target.value
    }
  }

  async function savePasskeyName(passkey: PasskeyRecord) {
    await run(async () => {
      await api.renamePasskey(passkey.id, editingPasskeyName.value.trim())
      cancelRenamePasskey()
      await load()
    }, t('security.passkey_renamed'))
  }

  async function removePasskey(passkey: PasskeyRecord) {
    await run(async () => {
      await api.removePasskey(passkey.id)
      await load()
    }, t('security.passkey_removed'))
  }

  function requestRemovePasskey(passkey: PasskeyRecord) {
    passkeyToRemove.value = passkey
    removePasskeyDialogOpen.value = true
  }

  async function confirmRemovePasskey() {
    if (!passkeyToRemove.value) return

    await removePasskey(passkeyToRemove.value)
    removePasskeyDialogOpen.value = false
    passkeyToRemove.value = null
  }

  onMounted(() => run(load, ''))
  return {
    totp: {
      totpEnabled,
      restricted,
      totpEnrollment,
      totpCode,
      recoveryCodes,
      busy,
      totpConfirmationAction,
      totpConfirmationTitle,
      totpConfirmationDescription,
      totpConfirmationButton,
      beginTotp,
      confirmTotp,
      copyRecoveryCodes,
      requestRegenerateCodes,
      requestDisableTotp,
      confirmTotpAction,
    },
    passkeys: {
      restricted,
      passkeyName,
      passkeys,
      passkeysSupported,
      editingPasskeyId,
      editingPasskeyName,
      addPasskeyDialogOpen,
      removePasskeyDialogOpen,
      passkeyToRemove,
      canAddPasskey,
      formatLastUsed,
      addPasskey,
      startRenamePasskey,
      cancelRenamePasskey,
      updateEditingPasskeyName,
      savePasskeyName,
      requestRemovePasskey,
      confirmRemovePasskey,
      busy,
    },
    feedback: { busy, successMessage, errorMessage, successToastOpen, errorToastOpen },
  }
}
