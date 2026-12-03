<script setup lang="ts">
import { PhPlus, PhTrash } from '@phosphor-icons/vue'
import { PhArrowCounterClockwise, PhFloppyDisk } from '@phosphor-icons/vue'
import { useI18n } from 'vue-i18n'
import PagePublishStateIndicator from '@/components/profile/PagePublishStateIndicator.vue'
import type { useSecurityEnrollment } from '@/composables/useSecurityEnrollment'
import {
  DialogContent,
  DialogDescription,
  DialogOverlay,
  DialogPortal,
  DialogRoot,
  DialogTitle,
  DialogTrigger,
} from 'reka-ui'
import { SquarePen } from '@lucide/vue'
import DialogCloseButton from '@/components/ui/DialogCloseButton.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
const props = defineProps<{
  state: ReturnType<typeof useSecurityEnrollment>['passkeys']
  borderHeading?: boolean
}>()
const { t } = useI18n()
const {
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
} = props.state
</script>
<template>
  <section
    class="card settings-section"
    :class="{ 'card--border-heading': borderHeading }"
  >
    <div>
      <h2
        class="section-title security-method-heading"
        :class="{ 'card-border-heading': borderHeading }"
      >
        <span>{{ t('security.passkeys') }}</span>
        <span
          role="img"
          :aria-label="
            passkeys.length > 0 ? t('security.factor_enabled') : t('security.factor_disabled')
          "
          :title="
            passkeys.length > 0 ? t('security.factor_enabled') : t('security.factor_disabled')
          "
        >
          <PagePublishStateIndicator
            :published="passkeys.length > 0"
            aria-hidden="true"
          />
        </span>
      </h2>
      <div class="section-desc">{{ t('security.passkeys_help') }}</div>
    </div>
    <Transition name="collapse">
      <div
        v-if="passkeys.length"
        class="passkey-list"
      >
        <div
          v-for="passkey in passkeys"
          :key="passkey.id"
        >
          <div class="passkey-row">
            <input
              :value="editingPasskeyId === passkey.id ? editingPasskeyName : passkey.name"
              :readonly="editingPasskeyId !== passkey.id"
              :aria-label="t('security.passkey_name')"
              @input="updateEditingPasskeyName"
            />
            <button
              v-if="!restricted && editingPasskeyId !== passkey.id"
              class="btn btn-icon"
              :disabled="busy"
              :title="t('security.rename')"
              :aria-label="t('security.rename')"
              @click="startRenamePasskey(passkey)"
            >
              <SquarePen
                :size="16"
                aria-hidden="true"
              />
            </button>
            <button
              v-else-if="!restricted"
              class="btn btn-primary btn-icon"
              :disabled="busy || editingPasskeyName.trim().length === 0"
              :title="t('common.save')"
              :aria-label="t('common.save')"
              @click="savePasskeyName(passkey)"
            >
              <PhFloppyDisk
                :size="16"
                aria-hidden="true"
              />
            </button>
            <button
              v-if="!restricted && editingPasskeyId !== passkey.id"
              class="btn btn-icon btn-danger-ghost"
              :disabled="busy"
              :title="t('security.remove')"
              :aria-label="t('security.remove')"
              @click="requestRemovePasskey(passkey)"
            >
              <PhTrash
                :size="16"
                aria-hidden="true"
              />
            </button>
            <button
              v-else-if="!restricted"
              class="btn btn-icon"
              :disabled="busy"
              :title="t('common.cancel')"
              :aria-label="t('common.cancel')"
              @click="cancelRenamePasskey"
            >
              <PhArrowCounterClockwise
                :size="16"
                aria-hidden="true"
              />
            </button>
          </div>

          <small style="color: var(--muted-foreground)">
            {{ t('security.last_used', { value: formatLastUsed(passkey.last_used_at) }) }}
          </small>
        </div>
      </div>
    </Transition>
    <div
      v-if="passkeysSupported"
      class="button-row"
    >
      <DialogRoot v-model:open="addPasskeyDialogOpen">
        <DialogTrigger
          class="btn btn-secondary"
          :disabled="busy"
          :title="t('security.add_passkey')"
        >
          <PhPlus
            :size="16"
            aria-hidden="true"
          />
          {{ t('security.add_passkey') }}
        </DialogTrigger>
        <DialogPortal>
          <DialogOverlay class="dialog-overlay" />
          <DialogContent class="dialog-content passkey-dialog">
            <div class="passkey-dialog__header">
              <div>
                <DialogTitle class="passkey-dialog__title">{{
                  t('security.add_passkey')
                }}</DialogTitle>
                <DialogDescription class="passkey-dialog__desc">{{
                  t('security.passkeys_help')
                }}</DialogDescription>
              </div>
              <DialogCloseButton />
            </div>
            <div class="passkey-name-row">
              <label
                class="madlink-dense-label"
                for="new-passkey-name"
                >{{ t('security.new_passkey_name') }}</label
              >
              <div class="passkey-name-input">
                <input
                  id="new-passkey-name"
                  v-model="passkeyName"
                  :placeholder="t('security.this_device')"
                  autocomplete="off"
                />
                <button
                  class="btn btn-primary btn-icon"
                  :disabled="busy || !canAddPasskey"
                  :title="t('security.add_passkey')"
                  :aria-label="t('security.add_passkey')"
                  @click="addPasskey"
                >
                  <PhPlus
                    :size="16"
                    aria-hidden="true"
                  />
                </button>
              </div>
            </div>
          </DialogContent>
        </DialogPortal>
      </DialogRoot>
    </div>

    <div
      v-else
      class="form-help"
    >
      {{ t('security.passkeys_unsupported') }}
    </div>
  </section>
  <ConfirmDialog
    :open="removePasskeyDialogOpen"
    :title="t('security.remove_passkey_confirmation_title')"
    :description="t('security.remove_passkey_confirmation_description')"
    :confirm-text="t('common.delete')"
    :loading="busy"
    danger
    @update:open="removePasskeyDialogOpen = $event"
    @cancel="passkeyToRemove = null"
    @confirm="confirmRemovePasskey"
  />
</template>
<style scoped>
.security-method-heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  margin: 0;
}
.security-method-heading > span:last-child {
  display: flex;
  flex-shrink: 0;
  padding: 6px;
}

.settings-section {
  padding: 16px;
  display: grid;
  align-content: start;
  gap: 14px;
  min-width: 0;
}
.button-row {
  display: flex;
  gap: 10px;
  flex-wrap: wrap;
}

.passkey-list {
  display: grid;
  gap: 16px;
}
.passkey-row {
  display: flex;
  align-items: center;
  gap: 8px;
}
.passkey-row input {
  flex: 1;
  min-width: 0;
}
.passkey-dialog {
  width: min(480px, calc(100vw - 32px));
}
.passkey-dialog__header {
  display: flex;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 16px;
}
.passkey-name-row {
  display: grid;
  gap: 8px;
}
.passkey-name-input {
  display: flex;
  gap: 8px;
}
.passkey-name-input input {
  min-width: 0;
  flex: 1;
}
</style>
